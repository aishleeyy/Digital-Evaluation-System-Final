<?php

namespace App\Services;

use App\Models\EvaluationAnswer;
use App\Models\EvaluationQuestion;
use Illuminate\Support\Facades\DB;

class DashboardStatistics
{
    private const SCALE = [
        'outstanding' => 5.0,
        'very satisfactory' => 4.0,
        'satisfactory' => 3.0,
        'needs improvement' => 2.0,
        'poor' => 1.0,
    ];

    public function summarize(array $values): array
    {
        sort($values, SORT_NUMERIC);
        $count = count($values);
        if (!$count) return ['count' => 0, 'mean' => null, 'median' => null, 'modes' => []];
        $frequencies = array_count_values(array_map('strval', $values));
        $max = max($frequencies);
        $mostFrequent = array_keys(array_filter($frequencies, fn ($frequency) => $frequency === $max));
        $modes = $max > 1 && (count($frequencies) === 1 || count($mostFrequent) < count($frequencies)) ? $mostFrequent : [];
        return [
            'count' => $count,
            'mean' => round(array_sum($values) / $count, 2),
            'median' => ($values[(int) floor(($count - 1) / 2)] + $values[(int) floor($count / 2)]) / 2,
            'modes' => array_map('floatval', $modes),
        ];
    }

    public function forEvent(int $eventId, ?int $dayId): array
    {
        $visits = DB::table('participants as p')
            ->leftJoin('bingo_cards as c', 'c.participant_id', '=', 'p.id')
            ->leftJoin('bingo_card_booths as b', function ($join) {
                // Stamps granted for an inactive booth are not visits.
                $join->on('b.bingo_card_id', '=', 'c.id')->where('b.status', 'completed')->whereNull('b.completion_source');
            })
            ->where('p.event_id', $eventId)->where('p.is_plan_b', false)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('manual_cards')->whereColumn('manual_cards.participant_id', 'p.id'))
            ->when($dayId, fn ($q) => $q->where('p.registered_event_day_id', $dayId))
            ->groupBy('p.id')->selectRaw('COUNT(b.id) as visits')->pluck('visits')->map(fn ($n) => (int) $n)->all();

        $questions = EvaluationQuestion::where('event_id', $eventId)->orderBy('sort_order')->orderBy('id')->get();
        $answers = EvaluationAnswer::whereHas('evaluation.participant', function ($q) use ($eventId, $dayId) {
            $q->where('event_id', $eventId)->when($dayId, fn ($query) => $query->where('registered_event_day_id', $dayId));
        })->get()->groupBy('evaluation_question_id');
        $questions = $questions->filter(fn (EvaluationQuestion $question) => $question->is_active || $answers->has($question->id));

        $ratings = [];
        $overallScores = [];
        $distributions = [];
        $attendAgain = [];
        $experienceScores = [];
        foreach ($questions as $question) {
            $values = $answers->get($question->id, collect())
                ->flatMap(fn ($answer) => $this->answerValues($answer->answer))
                ->filter(fn ($value) => $value !== '' && $value !== null);
            $distribution = $values->countBy()->sortKeys()->map(fn ($count, $value) => [
                'answer' => (string) $value,
                'count' => $count,
                'percentage' => $values->count() ? round($count / $values->count() * 100, 2) : null,
            ])->values()->all();

            if (str_contains(mb_strtolower($question->question), 'how did you') || str_contains(mb_strtolower($question->question), 'hear about')) {
                $distributions[] = ['question' => $question->question, 'count' => $values->count(), 'responses' => $distribution];
            }
            if (str_contains(mb_strtolower($question->question), 'attend this event again') || str_contains(mb_strtolower($question->question), 'attend again')) {
                $attendAgain = ['question' => $question->question, 'count' => $values->count(), 'responses' => $distribution];
            }

            $ratingOptions = collect($question->options ?? [])->map(fn ($option) => mb_strtolower(trim((string) $option)));
            $isRatingQuestion = $question->type === 'rating'
                || ($question->type === 'choice' && $ratingOptions->count() >= 3 && $ratingOptions->every(fn ($option) => isset(self::SCALE[$option])));
            $scores = $values->map(fn ($value) => $this->score($question, $value))->filter(fn ($score) => $score !== null)->values()->all();
            if ($isRatingQuestion) {
                if ($scores) array_push($overallScores, ...$scores);
                $ratings[] = ['question_id' => $question->id, 'question' => $question->question] + $this->summarize($scores);
                if (str_contains(mb_strtolower($question->question), 'overall experience') && $scores) array_push($experienceScores, ...$scores);
            }
        }

        usort($ratings, fn ($left, $right) => ($right['mean'] ?? 0) <=> ($left['mean'] ?? 0));

        $topUsers = DB::table('participants as p')
            ->leftJoin('bingo_cards as c', 'c.participant_id', '=', 'p.id')
            ->leftJoin('bingo_card_booths as b', function ($join) use ($dayId) {
                $join->on('b.bingo_card_id', '=', 'c.id')->where('b.status', 'completed')->whereNull('b.completion_source')
                    ->when($dayId, fn ($query) => $query->where('b.event_day_id', $dayId));
            })
            ->leftJoin('evaluations as e', 'e.participant_id', '=', 'p.id')
            ->where('p.event_id', $eventId)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('manual_cards')
                ->whereColumn('manual_cards.participant_id', 'p.id'))
            ->when($dayId, fn ($query) => $query->where('p.registered_event_day_id', $dayId))
            ->groupBy('p.id', 'p.participant_code', 'p.sector', 'p.is_plan_b')
            ->select('p.participant_code', 'p.sector as affiliation', 'p.is_plan_b')
            ->selectRaw('COUNT(DISTINCT b.id) as booths_scanned')
            ->selectRaw('CASE WHEN p.is_plan_b = 1 THEN 1 ELSE COUNT(DISTINCT b.id) END as activity_count')
            ->selectRaw("CASE WHEN p.is_plan_b = 1 THEN 'Plan B evaluation' ELSE 'booth scans' END as activity_type")
            ->havingRaw('(p.is_plan_b = 1 AND COUNT(DISTINCT e.id) > 0) OR (p.is_plan_b = 0 AND COUNT(DISTINCT b.id) > 0)')
            ->orderByDesc('activity_count')->orderBy('p.participant_code')
            ->get();

        $topAffiliations = DB::table('participants')
            ->where('event_id', $eventId)
            ->whereIn('sector', [
                'Government',
                'Private Sector',
                'Academia',
                'Non-Profit / NGO',
                'Individual',
                'Other',
            ])
            ->when($dayId, fn ($query) => $query->where('registered_event_day_id', $dayId))
            ->groupBy('sector')
            ->selectRaw('sector as affiliation, COUNT(DISTINCT id) as participant_count')
            ->orderByRaw('COUNT(DISTINCT id) DESC')
            ->orderBy('sector')
            ->get();

        return [
            'evaluation_overall' => $this->summarize($overallScores),
            'evaluation_experience' => $this->summarize($experienceScores),
            'booth_visits' => $this->summarize($visits),
            'evaluation_ratings' => $ratings,
            'evaluation_discovery' => $distributions,
            'evaluation_attend_again' => $attendAgain,
            'top_users' => $topUsers,
            'top_affiliations' => $topAffiliations,
        ];
    }

    private function answerValues(mixed $raw): array
    {
        $decoded = json_decode((string) $raw, true);
        $value = is_scalar($decoded) ? $decoded : $raw;
        return is_array($value) ? $value : [$value];
    }

    private function score(EvaluationQuestion $question, mixed $value): ?float
    {
        if ($question->type === 'rating' && is_numeric($value)) {
            $score = (float) $value;
            return $score >= 1 && $score <= 5 ? $score : null;
        }
        if ($question->type !== 'choice') return null;
        $options = collect($question->options ?? [])->map(fn ($option) => mb_strtolower(trim((string) $option)));
        if ($options->count() < 3 || !$options->every(fn ($option) => isset(self::SCALE[$option]))) return null;
        return self::SCALE[mb_strtolower(trim((string) $value))] ?? null;
    }
}
