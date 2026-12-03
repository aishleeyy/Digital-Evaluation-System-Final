<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventDataArchive
{
    public const REASON_EVENT_DATA_ARCHIVED = 'event_data_archived';
    public const REASON_INVENTORY_SNAPSHOT = 'inventory_snapshot';
    public const REASON_LAUNCH_STATE_SNAPSHOT = 'launch_state_snapshot';

    /** Parent tables first, so a restore satisfies every foreign key. */
    public const ARCHIVED_ACTIVITY_TABLES = [
        'event_days',
        'participants',
        'participant_devices',
        'bingo_cards',
        'bingo_card_booths',
        'evaluations',
        'evaluation_answers',
        'evaluation_booth_ratings',
        'manual_cards',
        'game_sessions',
        'game_attempts',
        'prize_releases',
        'system_launch_audits',
        'event_day_archives',
        'activity_logs',
    ];

    /** Short-lived credentials have no historical value and must never be revived. */
    public const DISCARDED_SECURITY_TABLES = [
        'admin_action_authorizations',
        'participant_sessions',
    ];

    private const SECRET_COLUMNS = ['password', 'remember_token', 'token', 'token_hash', 'token_encrypted', 'session_token'];

    private const LAUNCH_STATE_COLUMNS = [
        'is_live', 'system_status', 'launched_at', 'launched_by', 'stopped_at', 'stopped_by',
        'stopped_event_day_id', 'shutdown_batch_id', 'reopened_at', 'reopened_by',
    ];

    private array $columnCache = [];

    /** Preserve the complete application record while never copying credentials. */
    public function archiveModel(Model $model, string $reason = 'record_removed', ?string $batchId = null): void
    {
        $data = $this->withoutSecrets($model->getAttributes());

        DB::table('event_data_archives')->insert(
            $this->archiveRow($model->getTable(), $model->getKey(), $data, $reason, $batchId)
        );
    }

    /** Archive every row of a table; chunking keeps memory flat on large event days. */
    public function archiveTable(string $table, string $reason = self::REASON_EVENT_DATA_ARCHIVED, ?string $batchId = null): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        $count = 0;
        DB::table($table)->orderBy('id')->chunk(500, function ($rows) use ($table, $reason, $batchId, &$count) {
            $archiveRows = $rows->map(function ($row) use ($table, $reason, $batchId) {
                $data = $this->withoutSecrets((array) $row);

                return $this->archiveRow($table, $data['id'] ?? null, $data, $reason, $batchId);
            })->all();

            DB::table('event_data_archives')->insert($archiveRows);
            $count += count($archiveRows);
        });

        return $count;
    }

    /**
     * Copy all event activity into the archive, then remove it from the live tables.
     * Admin accounts, booths, prizes and evaluation questions stay in place.
     */
    public function archiveEventActivity(): array
    {
        $batchId = (string) Str::uuid();
        $archived = [];

        $this->archiveTable('prizes', self::REASON_INVENTORY_SNAPSHOT, $batchId);
        $this->archiveTable('rewards', self::REASON_INVENTORY_SNAPSHOT, $batchId);
        $this->archiveTable('events', self::REASON_LAUNCH_STATE_SNAPSHOT, $batchId);

        foreach (self::ARCHIVED_ACTIVITY_TABLES as $table) {
            $archived[$table] = $this->archiveTable($table, self::REASON_EVENT_DATA_ARCHIVED, $batchId);
        }

        // Children first so foreign keys never cascade into rows that were not archived.
        foreach ([...self::DISCARDED_SECURITY_TABLES, ...array_reverse(self::ARCHIVED_ACTIVITY_TABLES)] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }

        return ['batch_id' => $batchId, 'archived' => $archived];
    }

    /** Put an archived Archive Data batch back, exactly as it was before archiving. */
    public function restoreBatch(string $batchId, int $restoredBy): array
    {
        return DB::transaction(function () use ($batchId, $restoredBy) {
            $this->assertSystemNotLive();

            $batch = DB::table('event_data_archives')->where('batch_id', $batchId);
            if (!(clone $batch)->exists()) {
                abort(response()->json(['message' => 'Archive batch not found.'], 404));
            }

            // Check if this batch is already currently loaded in the active database
            $batchParticipantIds = (clone $batch)->where('source_table', 'participants')->pluck('source_id')->filter()->all();
            if (!empty($batchParticipantIds) && DB::table('participants')->whereIn('id', $batchParticipantIds)->exists()) {
                abort(response()->json(['message' => 'This archive batch is currently active in the system.'], 409));
            }
            $batchDayIds = (clone $batch)->where('source_table', 'event_days')->pluck('source_id')->filter()->all();
            if (!empty($batchDayIds) && DB::table('event_days')->whereIn('id', $batchDayIds)->exists()) {
                abort(response()->json(['message' => 'This archive batch is currently active in the system.'], 409));
            }

            // If active event activity currently exists from a different date/session (e.g. today Oct 22),
            // safely archive it into its own batch first so the user can switch back anytime without losing data.
            if (DB::table('participants')->exists() || DB::table('event_days')->exists()) {
                $this->archiveEventActivity();
            } else {
                // Ensure all activity tables are cleared before re-inserting
                foreach ([...self::DISCARDED_SECURITY_TABLES, ...array_reverse(self::ARCHIVED_ACTIVITY_TABLES)] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }
            }

            $restored = [];
            try {
                foreach (self::ARCHIVED_ACTIVITY_TABLES as $table) {
                    $restored[$table] = $this->reinsert(
                        $table,
                        (clone $batch)->where('source_table', $table)->where('reason', self::REASON_EVENT_DATA_ARCHIVED)
                    );
                }
                $this->restoreSnapshots(clone $batch);
            } catch (QueryException $error) {
                report($error);
                abort(response()->json([
                    'message' => 'The archive could not be restored because some referenced setup records (booths, prizes, or questions) no longer exist. Nothing was changed.',
                ], 409));
            }

            // Clear restored_at on all other batches so ONLY the currently restored batch is marked active
            DB::table('event_data_archives')
                ->where('batch_id', '!=', $batchId)
                ->whereNotNull('restored_at')
                ->update(['restored_at' => null, 'restored_by' => null]);

            (clone $batch)->update(['restored_at' => now(), 'restored_by' => $restoredBy]);

            return $restored;
        });
    }

    /** Restore one individually removed record (a prize, question, or Event Day). */
    public function restoreRecord(int $archiveId, int $restoredBy): object
    {
        return DB::transaction(function () use ($archiveId, $restoredBy) {
            $this->assertSystemNotLive();

            $archive = DB::table('event_data_archives')->lockForUpdate()->find($archiveId);
            if (!$archive) {
                abort(response()->json(['message' => 'Archived record not found.'], 404));
            }
            if ($archive->restored_at) {
                abort(response()->json(['message' => 'This record has already been restored.'], 409));
            }
            if ($archive->batch_id) {
                abort(response()->json(['message' => 'This record belongs to an Archive Data batch. Restore the whole batch to keep its history consistent.'], 409));
            }
            if (!Schema::hasTable($archive->source_table)) {
                abort(response()->json(['message' => 'The original table for this record no longer exists.'], 409));
            }
            if ($archive->source_id !== null && DB::table($archive->source_table)->where('id', $archive->source_id)->exists()) {
                abort(response()->json(['message' => 'A record with the same ID already exists, so this archive cannot be restored.'], 409));
            }

            try {
                DB::table($archive->source_table)->insert(
                    $this->restorableData($archive->source_table, json_decode($archive->record_data, true))
                );
            } catch (QueryException $error) {
                report($error);
                abort(response()->json([
                    'message' => 'This record refers to data that no longer exists (for example, its Event Day), so it cannot be restored.',
                ], 409));
            }

            DB::table('event_data_archives')->where('id', $archiveId)
                ->update(['restored_at' => now(), 'restored_by' => $restoredBy]);

            return DB::table('event_data_archives')->find($archiveId);
        });
    }

    private function reinsert(string $table, $archiveQuery): int
    {
        $count = 0;
        $archiveQuery->orderBy('id')->chunk(500, function ($archives) use ($table, &$count) {
            $rows = $archives->map(fn ($archive) => $this->restorableData($table, json_decode($archive->record_data, true)))->all();
            DB::table($table)->insert($rows);
            $count += count($rows);
        });

        return $count;
    }

    private function restoreSnapshots($batch): void
    {
        foreach ((clone $batch)->where('reason', self::REASON_INVENTORY_SNAPSHOT)->get() as $snapshot) {
            $data = json_decode($snapshot->record_data, true);
            $columns = $snapshot->source_table === 'prizes'
                ? ['current_inventory', 'is_unlimited', 'event_day_id']
                : ['redeemed'];
            DB::table($snapshot->source_table)->where('id', $snapshot->source_id)
                ->update(array_intersect_key($data, array_flip($columns)));
        }

        foreach ((clone $batch)->where('reason', self::REASON_LAUNCH_STATE_SNAPSHOT)->get() as $snapshot) {
            $data = json_decode($snapshot->record_data, true);
            DB::table('events')->where('id', $snapshot->source_id)
                ->update(array_intersect_key($data, array_flip(self::LAUNCH_STATE_COLUMNS)));
        }
    }

    private function assertSystemNotLive(): void
    {
        $live = Event::query()->orderBy('id')->lockForUpdate()->get()->contains(fn (Event $event) =>
            ($event->system_status ?? ($event->is_live ? Event::SYSTEM_LIVE : Event::SYSTEM_NOT_LIVE)) === Event::SYSTEM_LIVE
        );
        if ($live) {
            throw ValidationException::withMessages(['event' => 'Stop the live system before restoring archived records.']);
        }
    }

    /** Drop columns that were removed from the schema after the record was archived. */
    private function restorableData(string $table, array $data): array
    {
        $this->columnCache[$table] ??= array_flip(Schema::getColumnListing($table));

        return array_intersect_key($data, $this->columnCache[$table]);
    }

    private function withoutSecrets(array $data): array
    {
        return array_diff_key($data, array_flip(self::SECRET_COLUMNS));
    }

    private function archiveRow(string $table, mixed $id, array $data, string $reason, ?string $batchId): array
    {
        return [
            'source_table' => $table,
            'source_id' => $id === null ? null : (string) $id,
            'event_id' => $table === 'events' ? $id : ($data['event_id'] ?? null),
            'archived_by' => auth()->id(),
            'reason' => $reason,
            'batch_id' => $batchId,
            'record_data' => json_encode($data, JSON_THROW_ON_ERROR),
            'archived_at' => now(),
        ];
    }
}
