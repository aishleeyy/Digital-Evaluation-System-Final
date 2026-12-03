<?php

namespace App\Observers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ActivityObserver
{
    public function created(Model $model): void { $this->record($model, 'created'); }
    public function updated(Model $model): void { $this->record($model, 'updated'); }
    public function deleted(Model $model): void { $this->record($model, 'deleted'); }

    private function record(Model $model, string $action): void
    {
        // Migration/seed imports have their own lifecycle; log application operations.
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return;
        }
        $eventId = $model->event_id;
        if ($model instanceof \App\Models\Event) {
            $eventId = $model->id;
        } elseif (!$eventId && $model->participant_id) {
            $eventId = DB::table('participants')->where('id', $model->participant_id)->value('event_id');
        } elseif ($model instanceof \App\Models\BingoCardBooth) {
            $eventId = DB::table('bingo_cards')->join('participants', 'participants.id', '=', 'bingo_cards.participant_id')
                ->where('bingo_cards.id', $model->bingo_card_id)->value('participants.event_id');
        } elseif ($model instanceof \App\Models\EvaluationAnswer) {
            $eventId = DB::table('evaluations')->join('participants', 'participants.id', '=', 'evaluations.participant_id')
                ->where('evaluations.id', $model->evaluation_id)->value('participants.event_id');
        }
        $sanitize = fn (array $values) => array_diff_key($values, array_flip([
            'password', 'remember_token', 'session_token', 'token', 'qr_token', 'qr_code', 'code',
            'prize_code', 'authorization_token', 'device_token', 'qr_value',
        ]));
        $before = $action === 'created' ? null : $sanitize($model->getRawOriginal());
        $after = $action === 'deleted' ? null : $sanitize($model->getAttributes());
        DB::table('activity_logs')->insert([
            'event_id' => $eventId,
            'actor_label' => app(\App\Services\ActivityActor::class)->label(request()),
            'admin_id' => auth()->user()?->is_admin ? auth()->id() : null,
            'action' => $action,
            'subject_type' => class_basename($model),
            'subject_id' => $model->getKey(),
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
