import {
  CommonModule
} from '@angular/common';

import {
  Component,
  OnInit,
  signal
} from '@angular/core';

import {
  FormsModule
} from '@angular/forms';

import {
  environment
} from '../../../environments/environment';

import {
  EventContextService
} from '../../core/event-context';


const API_BASE =
  environment.apiBaseUrl;


type QuestionType =
  | 'rating'
  | 'choice'
  | 'multi_choice'
  | 'text';


interface EvaluationRow {

  id: number;

  participant_code: string;

  participant_name: string | null;

  submitted_at: string;

  answers: Array<{
    question: string;
    answer: string;
    type: string;
  }>;

  wheel_spun: boolean;

  prize: string | null;

  prize_type?: string | null;
}


interface QuestionRow {

  id: number;

  event_id: number;

  question: string;

  type: QuestionType;

  options: string[] | null;

  required: boolean;

  is_active: boolean;

  sort_order: number;
}


interface QuestionForm {

  question: string;

  type: QuestionType;

  optionsText: string;

  required: boolean;

  is_active: boolean;

  sort_order: number;
}


@Component({

  selector:
    'app-admin-evaluations',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule
  ],

  templateUrl:
    './evaluations.html',

  styleUrls: [
    './evaluations.scss'
  ]
})
export class Evaluations
  implements OnInit {


  evaluations =
    signal<EvaluationRow[]>(
      []
    );


  questions =
    signal<QuestionRow[]>(
      []
    );


  selected =
    signal<EvaluationRow | null>(
      null
    );


  loading =
    signal(
      true
    );


  saving =
    signal(
      false
    );


  error =
    signal<string | null>(
      null
    );


  eventId =
    signal(
      1
    );


  editingId =
    signal<number | null>(
      null
    );


  form: QuestionForm = {

    question:
      '',

    type:
      'choice',

    optionsText:
      [
        'Outstanding',
        'Very Satisfactory',
        'Satisfactory',
        'Needs Improvement',
        'Poor'
      ].join(
        '\n'
      ),

    required:
      true,

    is_active:
      true,

    sort_order:
      1
  };


  constructor(
    private eventContext:
      EventContextService
  ) {
  }


  ngOnInit():
    void {

    void this.bootstrap();
  }


  /*
  |--------------------------------------------------------------------------
  | HEADERS
  |--------------------------------------------------------------------------
  */

  private headers(
    json = false
  ): HeadersInit {

    const headers: Record<string, string> = {

      Authorization:
        `Bearer ${
          localStorage.getItem(
            'admin_token'
          )
          ||
          ''
        }`,

      Accept:
        'application/json'
    };


    if (
      json
    ) {

      headers[
        'Content-Type'
      ] =
        'application/json';
    }


    return headers;
  }


  /*
  |--------------------------------------------------------------------------
  | BOOTSTRAP
  |--------------------------------------------------------------------------
  */

  private async bootstrap():
    Promise<void> {

    try {

      this.eventId.set(
        await this
          .eventContext
          .getActiveEventId()
      );


      await Promise.all([
        this.loadEvaluations(),
        this.loadQuestions()
      ]);

    }
    catch (
      error
    ) {

      console.error(
        'Failed to initialize Evaluations:',
        error
      );


      this.error.set(
        'Unable to load evaluation data.'
      );

    }
    finally {

      this.loading.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | LOAD EVALUATIONS
  |--------------------------------------------------------------------------
  */

  async loadEvaluations():
    Promise<void> {

    try {

      const response =
        await fetch(

          `${API_BASE}/admin/evaluations?event_id=${this.eventId()}`,

          {
            headers:
              this.headers()
          }
        );


      if (
        !response.ok
      ) {

        console.error(
          'Evaluation request failed:',
          response.status
        );


        return;
      }


      const data =
        await response.json();


      this.evaluations.set(

        Array.isArray(
          data
        )
          ?
          data
          :
          []
      );

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load evaluations:',
        error
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | LOAD QUESTIONS
  |--------------------------------------------------------------------------
  */

  async loadQuestions():
    Promise<void> {

    try {

      const response =
        await fetch(

          `${API_BASE}/admin/evaluation-questions?event_id=${this.eventId()}`,

          {
            headers:
              this.headers()
          }
        );


      if (
        !response.ok
      ) {

        console.error(
          'Question request failed:',
          response.status
        );


        return;
      }


      const data =
        await response.json();


      this.questions.set(

        Array.isArray(
          data
        )
          ?
          data
          :
          []
      );

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load evaluation questions:',
        error
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | RESPONSE DETAIL
  |--------------------------------------------------------------------------
  */

  view(
    row: EvaluationRow
  ): void {

    this.selected.set(
      row
    );
  }


  closeView():
    void {

    this.selected.set(
      null
    );
  }


  /*
  |--------------------------------------------------------------------------
  | QUESTION TYPE HELPERS
  |--------------------------------------------------------------------------
  */

  usesOptions(
    type: QuestionType =
      this.form.type
  ): boolean {

    return (
      type === 'choice'
      ||
      type === 'multi_choice'
    );
  }


  questionTypeLabel(
    type: QuestionType
  ): string {

    switch (
      type
    ) {

      case 'choice':

        return 'Single Choice';


      case 'multi_choice':

        return 'Multiple Choice';


      case 'rating':

        return '1–5 Rating';


      case 'text':

        return 'Text';


      default:

        return type;
    }
  }


  /*
  |--------------------------------------------------------------------------
  | ADD QUESTION
  |--------------------------------------------------------------------------
  */

  startAdd():
    void {

    this.editingId.set(
      null
    );


    this.error.set(
      null
    );


    this.form = {

      question:
        '',

      type:
        'choice',

      optionsText:
        [
          'Outstanding',
          'Very Satisfactory',
          'Satisfactory',
          'Needs Improvement',
          'Poor'
        ].join(
          '\n'
        ),

      required:
        true,

      is_active:
        true,

      sort_order:
        this.questions().length
        +
        1
    };
  }


  /*
  |--------------------------------------------------------------------------
  | EDIT QUESTION
  |--------------------------------------------------------------------------
  */

  edit(
    question: QuestionRow
  ): void {

    this.editingId.set(
      question.id
    );


    this.error.set(
      null
    );


    this.form = {

      question:
        question.question,

      type:
        question.type,

      optionsText:
        (
          question.options
          ||
          []
        ).join(
          '\n'
        ),

      required:
        question.required,

      is_active:
        question.is_active,

      sort_order:
        question.sort_order
    };


    document
      .getElementById(
        'question-editor'
      )
      ?.scrollIntoView({
        behavior:
          'smooth'
      });
  }


  /*
  |--------------------------------------------------------------------------
  | SAVE QUESTION
  |--------------------------------------------------------------------------
  */

  async saveQuestion():
    Promise<void> {

    const questionText =
      this
        .form
        .question
        .trim();


    if (
      !questionText
    ) {

      this.error.set(
        'Question text is required.'
      );


      return;
    }


    if (
      this.usesOptions()
      &&
      !this
        .form
        .optionsText
        .trim()
    ) {

      this.error.set(
        'Choice questions must have at least one option.'
      );


      return;
    }


    this.saving.set(
      true
    );


    this.error.set(
      null
    );


    const editingId =
      this.editingId();


    const options: string[] | null =
      this.usesOptions()

        ?

        this
          .form
          .optionsText
          .split(
            '\n'
          )
          .map(
            (
              value
            ) =>
              value.trim()
          )
          .filter(
            (
              value
            ) =>
              value.length
              >
              0
          )

        :

        null;


    const payload = {

      event_id:
        this.eventId(),

      question:
        questionText,

      type:
        this.form.type,

      options,

      allow_other:
        false,

      required:
        this.form.required,

      is_active:
        this.form.is_active,

      sort_order:
        Number(
          this.form.sort_order
          ||
          0
        )
    };


    try {

      const url =
        editingId

          ?

          `${API_BASE}/admin/evaluation-questions/${editingId}`

          :

          `${API_BASE}/admin/evaluation-questions`;


      const response =
        await fetch(

          url,

          {
            method:
              editingId
                ?
                'PUT'
                :
                'POST',

            headers:
              this.headers(
                true
              ),

            body:
              JSON.stringify(
                payload
              )
          }
        );


      let data:
        any =
          {};


      try {

        data =
          await response.json();

      }
      catch {

        data =
          {};
      }


      if (
        !response.ok
      ) {

        this.error.set(

          data.message
          ||
          'Unable to save question.'
        );


        return;
      }


      await this.loadQuestions();


      this.startAdd();

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.error.set(
        'Network error while saving question.'
      );

    }
    finally {

      this.saving.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | DELETE / DEACTIVATE QUESTION
  |--------------------------------------------------------------------------
  */

  async deleteQuestion(
    question: QuestionRow
  ): Promise<void> {

    const confirmed =
      window.confirm(
        `Delete/deactivate "${question.question}"?`
      );


    if (
      !confirmed
    ) {

      return;
    }


    this.error.set(
      null
    );


    try {

      const response =
        await fetch(

          `${API_BASE}/admin/evaluation-questions/${question.id}`,

          {
            method:
              'DELETE',

            headers:
              this.headers()
          }
        );


      let data:
        any =
          {};


      try {

        data =
          await response.json();

      }
      catch {

        data =
          {};
      }


      if (
        !response.ok
      ) {

        this.error.set(

          data.message
          ||
          'Unable to delete question.'
        );


        return;
      }


      if (
        this.editingId()
        ===
        question.id
      ) {

        this.startAdd();
      }


      await this.loadQuestions();

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.error.set(
        'Network error while deleting question.'
      );
    }
  }
}