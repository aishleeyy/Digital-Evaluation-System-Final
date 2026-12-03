<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EvaluationConditionalFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Participant $participant;
    private EvaluationQuestion $date;
    private EvaluationQuestion $program;
    private EvaluationQuestion $source;
    private EvaluationQuestion $rating;

    protected function setUp(): void
    {
        parent::setUp();
        $event = Event::create(['name' => 'Evaluation Test', 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'status' => 'active', 'is_live' => true, 'system_status' => Event::SYSTEM_LIVE]);
        \App\Models\EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN']);
        $this->participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'EVAL-TEST', 'is_plan_b' => true]);
        $base = ['event_id' => $event->id, 'type' => 'choice', 'is_active' => true, 'required' => true, 'allow_other' => false];
        $this->date = EvaluationQuestion::create($base + ['question' => 'Date of Visit', 'options' => ['October 1', 'October 2', 'October 3'], 'sort_order' => 1]);
        $this->program = EvaluationQuestion::create($base + ['question' => 'Program', 'options' => ['Opening', 'Conference', 'Closing', 'Showcase'], 'date_question_id' => $this->date->id, 'programs_by_date' => ['October 1' => ['Opening', 'Showcase'], 'October 2' => ['Conference', 'Showcase'], 'October 3' => ['Closing']], 'sort_order' => 2]);
        $this->source = EvaluationQuestion::create($base + ['question' => 'Heard about us', 'options' => ['Social Media', 'Others'], 'sort_order' => 3]);
        $this->rating = EvaluationQuestion::create($base + ['question' => 'Quality', 'options' => ['Outstanding', 'Needs Improvement', 'Poor'], 'sort_order' => 4]);
        $this->withHeaders($this->participantSessionHeaders($this->participant));
    }

    private function payload(): array
    {
        return ['privacy_consent' => true, 'personal_information' => ['affiliation' => 'Government', 'contact_number' => '09123456789'], 'answers' => [
            ['question_id' => $this->date->id, 'answer' => 'October 1'],
            ['question_id' => $this->program->id, 'answer' => 'Opening'],
            ['question_id' => $this->source->id, 'answer' => 'Others', 'other_text' => ' Community radio '],
            ['question_id' => $this->rating->id, 'answer' => 'Poor', 'remarks' => ' Improve the sound system '],
        ]];
    }

    private function submit(array $payload)
    {
        return $this->postJson("/api/participants/{$this->participant->id}/evaluation", $payload);
    }

    public function test_saves_details_separately_and_exposes_them_to_admin(): void
    {
        $payload = $this->payload();
        $payload['personal_information']['affiliation'] = 'Other';
        $payload['personal_information']['affiliation_other'] = ' Community group ';
        $this->submit($payload)->assertCreated();
        $this->assertDatabaseHas('evaluation_answers', ['evaluation_question_id' => $this->rating->id, 'answer' => 'Poor', 'remarks' => 'Improve the sound system']);
        $this->assertDatabaseHas('evaluation_answers', ['evaluation_question_id' => $this->source->id, 'answer' => 'Others', 'other_text' => 'Community radio']);
        $admin = User::create(['name' => 'Admin', 'email' => 'eval@example.test', 'password' => 'test-secret', 'is_admin' => true]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/evaluations?event_id='.$this->participant->event_id)->assertOk()->assertJsonFragment(['remarks' => 'Improve the sound system'])->assertJsonFragment(['affiliation_other' => 'Community group']);
        $this->submit($payload)->assertOk();
        $this->assertSame(1, Evaluation::count());
    }

    public function test_contact_number_is_optional_but_must_be_complete_when_given(): void
    {
        foreach (['0912345678', '09abcdefghi'] as $invalid) {
            $payload = $this->payload();
            $payload['personal_information']['contact_number'] = $invalid;
            $this->submit($payload)->assertUnprocessable()->assertJsonValidationErrors('personal_information.contact_number');
        }

        $payload = $this->payload();
        unset($payload['personal_information']['contact_number']);
        $this->submit($payload)->assertCreated();
        $this->assertNull($this->participant->fresh()->contact_number);

        Evaluation::query()->delete();
        $payload['personal_information']['contact_number'] = null;
        $this->submit($payload)->assertSuccessful();
    }

    public function test_rejects_blank_details_and_out_of_day_programs_without_saving(): void
    {
        foreach ([null, '', " \t\n"] as $blank) {
            foreach (['other_text' => 2, 'remarks' => 3] as $field => $index) {
                $payload = $this->payload();
                $payload['answers'][$index][$field] = $blank;
                $this->submit($payload)->assertUnprocessable();
            }
        }
        $payload = $this->payload();
        $payload['answers'][1]['answer'] = 'Closing';
        $this->submit($payload)->assertUnprocessable();
        $this->assertSame(0, Evaluation::count());
    }

    public function test_clears_irrelevant_details_and_accepts_program_shared_between_days(): void
    {
        $payload = $this->payload();
        $payload['answers'][0]['answer'] = 'October 2';
        $payload['answers'][1]['answer'] = 'Showcase';
        $payload['answers'][2]['answer'] = 'Social Media';
        $payload['answers'][3]['answer'] = 'Outstanding';
        $payload['personal_information']['affiliation_other'] = 'stale';
        $this->submit($payload)->assertCreated();
        $this->assertDatabaseHas('evaluation_answers', ['evaluation_question_id' => $this->source->id, 'other_text' => null]);
        $this->assertDatabaseHas('evaluation_answers', ['evaluation_question_id' => $this->rating->id, 'remarks' => null]);
        $this->assertDatabaseHas('evaluations', ['affiliation_other' => null]);
    }

    public function test_rejects_malformed_duplicate_and_unknown_answers(): void
    {
        foreach ([[['nested']], ['bad' => ['nested']], true] as $value) {
            $payload = $this->payload();
            $payload['answers'][2]['answer'] = $value;
            $this->submit($payload)->assertUnprocessable();
        }
        $payload = $this->payload();
        $payload['answers'][] = $payload['answers'][0];
        $this->submit($payload)->assertUnprocessable();
        $payload = $this->payload();
        $payload['answers'][] = ['question_id' => 99999, 'answer' => 'test'];
        $this->submit($payload)->assertUnprocessable();
    }

    public function test_multi_choice_other_and_optional_low_rating_still_require_details(): void
    {
        $this->source->update(['type' => 'multi_choice', 'required' => false]);
        $this->rating->update(['required' => false]);
        $payload = $this->payload();
        $payload['answers'][2]['answer'] = ['Social Media', 'Others'];
        $payload['answers'][2]['other_text'] = '';
        $this->submit($payload)->assertUnprocessable();
        $payload['answers'][2]['other_text'] = 'Radio';
        $payload['answers'][3]['answer'] = 'Needs Improvement';
        $payload['answers'][3]['remarks'] = '';
        $this->submit($payload)->assertUnprocessable();
        $payload['answers'][3]['remarks'] = 'More seats';
        $this->submit($payload)->assertCreated();
    }

    public function test_affiliation_other_and_numeric_ratings_are_validated(): void
    {
        $payload = $this->payload();
        $payload['personal_information']['affiliation'] = 'Other';
        $payload['personal_information']['affiliation_other'] = '  ';
        $this->submit($payload)->assertUnprocessable();
        $payload['personal_information']['affiliation_other'] = 'Association';
        $this->rating->update(['type' => 'rating', 'options' => null]);
        $payload['answers'][3]['answer'] = '2garbage';
        $this->submit($payload)->assertUnprocessable();
        $payload['answers'][3]['answer'] = '2';
        $payload['answers'][3]['remarks'] = '';
        $this->submit($payload)->assertUnprocessable();
        $payload['answers'][3]['remarks'] = 'Improve seating';
        $this->submit($payload)->assertCreated();
    }

    public function test_rating_is_required_even_if_question_configuration_is_optional_and_comments_are_optional(): void
    {
        $this->rating->update(['required' => false]);
        $payload = $this->payload();
        $payload['answers'] = array_values(array_filter(
            $payload['answers'],
            fn ($answer) => $answer['question_id'] !== $this->rating->id
        ));
        $this->submit($payload)->assertUnprocessable()->assertJsonPath('message', 'Please answer: Quality');
        $this->assertSame(0, Evaluation::count());

        $comment = EvaluationQuestion::create([
            'event_id' => $this->participant->event_id,
            'question' => 'Comments and suggestions',
            'type' => 'text',
            'is_active' => true,
            'required' => false,
            'sort_order' => 5,
        ]);
        $payload = $this->payload();
        $payload['answers'][] = ['question_id' => $comment->id, 'answer' => ''];
        $this->submit($payload)->assertCreated();
        $this->assertDatabaseMissing('evaluation_answers', ['evaluation_question_id' => $comment->id]);
    }
    public function test_admin_can_edit_day_assignments_before_launch_but_cannot_assign_an_unknown_program(): void
    {
        Event::where('id', $this->participant->event_id)->update(['is_live' => false, 'system_status' => Event::SYSTEM_NOT_LIVE]);
        $admin = User::create(['name' => 'Admin', 'email' => 'schedule@example.test', 'password' => 'test-secret', 'is_admin' => true]);
        Sanctum::actingAs($admin);
        $payload = $this->program->toArray();
        $payload['programs_by_date']['October 3'] = ['Closing', 'Showcase'];
        $this->putJson('/api/admin/evaluation-questions/'.$this->program->id, $payload)->assertOk()->assertJsonPath('programs_by_date.October 3', ['Closing', 'Showcase']);
        $payload['programs_by_date']['October 3'] = ['Unknown program'];
        $this->putJson('/api/admin/evaluation-questions/'.$this->program->id, $payload)->assertUnprocessable();
        $this->deleteJson('/api/admin/evaluation-questions/'.$this->date->id)->assertUnprocessable();
    }

    public function test_free_text_does_not_trigger_choice_detail_rules(): void
    {
        $this->source->update(['type' => 'text']);
        $payload = $this->payload();
        $payload['answers'][2] = ['question_id' => $this->source->id, 'answer' => 'Others told me about the event'];
        $this->submit($payload)->assertCreated();
    }

}
