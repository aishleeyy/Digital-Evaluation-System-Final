<?php

namespace App\Services;

use App\Models\EvaluationAnswer;
use App\Models\EvaluationQuestion;
use Illuminate\Support\Facades\DB;

class DashboardStatistics
{
    public function summarize(array $values): array
    {
        sort($values, SORT_NUMERIC);
        $count = count($values);
        if (!$count) {
            return ['count' => 0, 'mean' => null, 'median' => null, 'modes' => []];
        }
        $frequencies = array_count_values(array_map('strval', $values));
        $max = max($frequencies);
        $modes = $max > 1 ? array_keys(array_filter($frequencies, fn ($n) => $n === $max)) : [];
        return [
            'count' => $count,
            'mean' => round(array_sum($values) / $count, 2),
            'median' => ($values[(int) floor(($count - 1) / 2)] + $values[(int) floor($count / 2)]) / 2,
            'modes' => array_map('floatval', $modes),
        ];
    }

    public function forEvent(int $eventId, ?int $dayId): array
    {
        // Include zero-visit digital participants. Day filters describe registration cohorts.
        $visits = DB::table('participants as p')
            ->leftJoin('bingo_cards as c', 'c.participant_id', '=', 'p.id')
            ->leftJoin('bingo_card_booths as b', function ($join) {
                $join->on('b.bingo_card_id', '=', 'c.id')->where('b.status', 'completed');
            })
            ->where('p.event_id', $eventId)->where('p.is_plan_b', false)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('manual_cards')->whereColumn('manual_cards.participant_id', 'p.id'))
            ->when($dayId, fn ($q) => $q->where('p.registered_event_day_id', $dayId))
            ->groupBy('p.id')->selectRaw('COUNT(b.id) as visits')->pluck('visits')->map(fn ($n) => (int) $n)->all();

        $questions = EvaluationQuestion::where('event_id', $eventId)->orderBy('sort_order')->get();
        $answers = EvaluationAnswer::whereHas('evaluation.participant', function ($q) use ($eventId, $dayId) {
            $q->where('event_id', $eventId)->when($dayId, fn ($q) => $q->where('registered_event_day_id', $dayId));
        })->get()->groupBy('evaluation_question_id');
        $ratings = [];
        $scale = ['outstanding' => 5, 'very satisfactory' => 4, 'satisfactory' => 3, 'needs improvement' => 2, 'poor' => 1];
        foreach ($questions as $question) {
            $options = collect($question->options ?? [])->map(fn ($v) => strtolower(trim((string) $v)));
            $scaled = $question->type === 'choice' && $options->count() >= 3 && $options->every(fn ($v) => isset($scale[$v]));
            if ($question->type !== 'rating' && !$scaled) {
                continue;
            }
            $scores = [];
            foreach ($answers->get($question->id, collect()) as $answer) {
                $raw = $answer->answer;
                $decoded = json_decode((string) $raw, true);
                $value = is_scalar($decoded) ? $decoded : $raw;
                $score = $scaled ? ($scale[strtolower(trim((string) $value))] ?? null) : (is_numeric($value) ? (float) $value : null);
                if ($score !== null && $score >= 1 && $score <= 5) {
                    $scores[] = $score;
                }
            }
            $ratings[] = ['question' => $question->question] + $this->summarize($scores);
        }
        return ['booth_visits' => $this->summarize($visits), 'evaluation_ratings' => $ratings];
    }
}
