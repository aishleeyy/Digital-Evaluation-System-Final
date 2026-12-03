<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EventDataArchive;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ArchiveController extends Controller
{
    private const TYPE_LABELS = [
        'participants' => 'Participant',
        'participant_devices' => 'Participant device',
        'bingo_cards' => 'Bingo card',
        'bingo_card_booths' => 'Booth visit',
        'evaluations' => 'Evaluation',
        'evaluation_answers' => 'Evaluation answer',
        'evaluation_booth_ratings' => 'Booth rating',
        'evaluation_questions' => 'Evaluation question',
        'manual_cards' => 'Manual card',
        'game_sessions' => 'Spin session',
        'game_attempts' => 'Game attempt',
        'prize_releases' => 'Prize release',
        'prizes' => 'Prize',
        'event_days' => 'Event Day',
        'event_day_archives' => 'Event Day summary',
        'system_launch_audits' => 'Launch audit',
        'activity_logs' => 'Activity log',
    ];

    private const REASON_LABELS = [
        EventDataArchive::REASON_EVENT_DATA_ARCHIVED => 'Archive Data',
        'event_data_cleared' => 'Clear Data (legacy)',
        'prize_removed' => 'Prize removed',
        'evaluation_question_removed' => 'Question removed',
        'event_day_removed' => 'Event Day removed',
        'record_removed' => 'Record removed',
    ];

    private const HIDDEN_REASONS = [
        EventDataArchive::REASON_INVENTORY_SNAPSHOT,
        EventDataArchive::REASON_LAUNCH_STATE_SNAPSHOT,
    ];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'source_table' => ['nullable', 'string', 'max:100'],
            'batch_id' => ['nullable', 'string', 'max:36'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ]);

        $page = $this->baseQuery()
            ->when($filters['source_table'] ?? null, fn ($query, $table) => $query->where('a.source_table', $table))
            ->when($filters['batch_id'] ?? null, fn ($query, $batch) => $query->where('a.batch_id', $batch))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('a.record_data', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('a.archived_at')
            ->orderByDesc('a.id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => collect($page->items())->map(fn ($row) => $this->summary($row))->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'types' => DB::table('event_data_archives')
                ->whereNotIn('reason', self::HIDDEN_REASONS)
                ->distinct()->orderBy('source_table')->pluck('source_table')
                ->map(fn ($table) => ['value' => $table, 'label' => self::TYPE_LABELS[$table] ?? $table])
                ->values(),
        ]);
    }

    public function batches(): JsonResponse
    {
        $latestRestoredBatchId = DB::table('event_data_archives')
            ->whereNotNull('batch_id')
            ->whereNotNull('restored_at')
            ->orderByDesc('restored_at')
            ->value('batch_id');

        if ($latestRestoredBatchId) {
            DB::table('event_data_archives')
                ->where('batch_id', '!=', $latestRestoredBatchId)
                ->whereNotNull('restored_at')
                ->update(['restored_at' => null, 'restored_by' => null]);
        }

        $batches = DB::table('event_data_archives as a')
            ->leftJoin('users as archiver', 'archiver.id', '=', 'a.archived_by')
            ->leftJoin('users as restorer', 'restorer.id', '=', 'a.restored_by')
            ->whereNotNull('a.batch_id')
            ->where('a.reason', EventDataArchive::REASON_EVENT_DATA_ARCHIVED)
            ->groupBy('a.batch_id', 'a.source_table')
            ->select(
                'a.batch_id', 'a.source_table',
                DB::raw('COUNT(*) as total'),
                DB::raw('MIN(a.archived_at) as archived_at'),
                DB::raw('MAX(a.restored_at) as restored_at'),
                DB::raw('MAX(archiver.name) as archived_by'),
                DB::raw('MAX(restorer.name) as restored_by')
            )
            ->get()
            ->groupBy('batch_id')
            ->map(fn ($rows, $batchId) => [
                'batch_id' => $batchId,
                'archived_at' => $rows->min('archived_at'),
                'archived_by' => $rows->pluck('archived_by')->filter()->first(),
                'restored_at' => $rows->max('restored_at'),
                'restored_by' => $rows->pluck('restored_by')->filter()->first(),
                'counts' => $rows->mapWithKeys(fn ($row) => [$row->source_table => (int) $row->total]),
                'total' => (int) $rows->sum('total'),
            ])
            ->sortByDesc('archived_at')
            ->values();

        return response()->json($batches);
    }

    public function show(int $archive): JsonResponse
    {
        $row = $this->baseQuery()->where('a.id', $archive)->first();
        abort_unless($row, 404, 'Archived record not found.');

        return response()->json([
            ...$this->summary($row),
            'record_data' => json_decode($row->record_data, true),
        ]);
    }

    public function restore(Request $request, int $archive, EventDataArchive $archives): JsonResponse
    {
        $archives->restoreRecord($archive, (int) $request->user()->id);
        $row = $this->baseQuery()->where('a.id', $archive)->first();

        return response()->json([
            'message' => ($this->summary($row)['type_label']).' restored to the active view.',
            'archive' => $this->summary($row),
        ]);
    }

    public function restoreBatch(Request $request, string $batch, EventDataArchive $archives): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        if (!Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'The admin password is incorrect.']);
        }

        $restored = $archives->restoreBatch($batch, (int) $request->user()->id);

        return response()->json([
            'message' => 'Archived event activity was restored. The system remains stopped until you launch it again.',
            'restored' => $restored,
        ]);
    }

    private function baseQuery()
    {
        return DB::table('event_data_archives as a')
            ->leftJoin('users as archiver', 'archiver.id', '=', 'a.archived_by')
            ->leftJoin('users as restorer', 'restorer.id', '=', 'a.restored_by')
            ->whereNotIn('a.reason', self::HIDDEN_REASONS)
            ->select('a.*', 'archiver.name as archived_by_name', 'restorer.name as restored_by_name');
    }

    private function summary(object $row): array
    {
        $data = json_decode($row->record_data, true) ?: [];

        return [
            'id' => $row->id,
            'source_table' => $row->source_table,
            'type_label' => self::TYPE_LABELS[$row->source_table] ?? $row->source_table,
            'source_id' => $row->source_id,
            'label' => $this->label($row->source_table, $data, $row->source_id),
            'reason' => $row->reason,
            'reason_label' => self::REASON_LABELS[$row->reason] ?? str_replace('_', ' ', $row->reason),
            'batch_id' => $row->batch_id,
            'archived_at' => $row->archived_at,
            'archived_by' => $row->archived_by_name,
            'restored_at' => $row->restored_at,
            'restored_by' => $row->restored_by_name,
            'can_restore' => !$row->restored_at && !$row->batch_id,
        ];
    }

    private function label(string $table, array $data, ?string $id): string
    {
        $label = match ($table) {
            'participants' => trim(($data['name'] ?? '').' '.(isset($data['participant_code']) ? "({$data['participant_code']})" : '')),
            'prizes' => $data['name'] ?? null,
            'event_days' => isset($data['day_number']) ? "Day {$data['day_number']} · ".($data['event_date'] ?? '') : null,
            'evaluation_questions' => $data['question'] ?? null,
            'manual_cards' => isset($data['card_number']) ? "Card {$data['card_number']}" : null,
            'prize_releases' => $data['prize_name'] ?? null,
            'activity_logs' => $this->humanizeActivityLog($data),
            'system_launch_audits' => $this->humanizeAudit($data),
            default => null,
        };

        return $label !== null && trim($label) !== '' ? $label : '#'.($id ?? '—');
    }

    private function humanizeActivityLog(array $data): string
    {
        $action = $data['action'] ?? '';
        $subjectType = $data['subject_type'] ?? '';
        $after = [];
        if (!empty($data['after'])) {
            $after = is_array($data['after']) ? $data['after'] : (json_decode($data['after'], true) ?: []);
        }

        if (!empty($after['description']) && !str_starts_with($action, 'operation_')) {
            return $after['description'];
        }

        if ($subjectType === 'API' || isset($after['path']) || str_starts_with($action, 'operation_')) {
            $path = $after['path'] ?? '';
            $status = (int) ($after['status'] ?? ($after['http_status'] ?? 200));

            if (str_contains($path, 'system-launch/start') || str_contains($path, 'system-launch/launch')) {
                return 'Started the system operations';
            }
            if (str_contains($path, 'system-launch/stop')) {
                return 'Stopped the system operations';
            }
            if (str_contains($path, 'system-launch/resume')) {
                return 'Resumed the system operations';
            }
            if (str_contains($path, 'system-launch/reopen')) {
                return 'Reopened the system operations';
            }
            if (str_contains($path, 'system-archive-data')) {
                return 'Archived event activity data';
            }
            if (str_contains($path, 'archives') && str_contains($path, 'restore')) {
                return 'Restored archived event data';
            }
            if (str_contains($path, 'prizes') && str_contains($path, 'release')) {
                return 'Released prize to winner';
            }
            if (str_contains($path, 'prizes')) {
                return 'Updated prize settings';
            }
            if (str_contains($path, 'booths')) {
                return 'Updated booth settings';
            }
            if (str_contains($path, 'questions')) {
                return 'Updated evaluation survey';
            }
            if (str_contains($path, 'event-days')) {
                return 'Updated Event Day schedule';
            }
            if (str_contains($path, 'manual-cards')) {
                return 'Issued physical/manual card';
            }
            if (str_contains($path, 'scan')) {
                return 'Scanned booth QR code';
            }
            if (str_contains($path, 'spin')) {
                return 'Spun prize wheel';
            }
            if (str_contains($path, 'evaluate')) {
                return 'Submitted evaluation response';
            }
            if (str_contains($path, 'register') || str_contains($path, 'participants')) {
                return 'Registered participant';
            }
            if (str_contains($path, 'login')) {
                return 'Administrator logged in';
            }
            if (str_contains($path, 'logout')) {
                return 'Administrator logged out';
            }

            if ($status >= 400 || $action === 'operation_rejected') {
                return 'System action blocked or rejected';
            }
            return 'Completed system operation';
        }

        $modelName = class_basename($subjectType);
        $friendlyModel = match ($modelName) {
            'Participant' => 'Participant',
            'EventDay' => 'Event Day',
            'Prize' => 'Prize',
            'PrizeRelease' => 'Prize release',
            'Booth' => 'Booth',
            'BingoCard' => 'Bingo card',
            'BingoCardBooth' => 'Booth stamp',
            'Evaluation' => 'Evaluation survey',
            'EvaluationAnswer' => 'Evaluation response',
            'ManualCard' => 'Physical card',
            'Event' => 'System settings',
            default => $modelName ?: 'Record',
        };

        return match ($action) {
            'created' => "Created new {$friendlyModel}",
            'updated' => "Updated {$friendlyModel}",
            'deleted' => "Removed {$friendlyModel}",
            default => str_replace('_', ' ', ucfirst($action))." ({$friendlyModel})",
        };
    }

    private function humanizeAudit(array $data): string
    {
        $action = $data['action'] ?? '';
        return match ($action) {
            'launch', 'start' => 'Started the system operations',
            'stop' => 'Stopped the system operations',
            'resume' => 'Resumed the system operations',
            'reopen' => 'Reopened the system operations',
            default => str_replace('_', ' ', ucfirst($action)),
        };
    }
}
