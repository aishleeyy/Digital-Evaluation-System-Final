import { participantFetch } from '../core/system-pause';
import {
  CommonModule
} from '@angular/common';

import {
  Component,
  HostListener,
  OnInit,
  computed,
  signal
} from '@angular/core';

import {
  FormsModule
} from '@angular/forms';

import {
  Router
} from '@angular/router';

import {
  environment
} from '../../environments/environment';
import { participantSessionHeaders } from '../core/participant-session';


const API_BASE =
  environment.apiBaseUrl;


type EvaluationQuestionType =
  | 'rating'
  | 'choice'
  | 'multi_choice'
  | 'text';


type EvaluationAnswerValue =
  | string
  | string[];


interface EvaluationQuestion {
  date_question_id?: number | null;
  programs_by_date?: Record<string, string[]> | null;
  id: number;

  question: string;

  type:
    EvaluationQuestionType;

  options:
    string[] | null;

  allow_other:
    boolean;

  required:
    boolean;

  is_active?:
    boolean;

  sort_order:
    number;
}


interface EvaluationQuestionsResponse {

  participant?: {
    id:
      number;

    code:
      string;

    name:
      string | null;

    affiliation:
      string | null;

    contact_number:
      string | null;
  };


  affiliation_options?:
    string[];


  questions?:
    EvaluationQuestion[];


  message?:
    string;
}


interface EvaluationStatusResponse {
  participant_id?:
    number;

  participant_code?:
    string;

  bingo_complete?:
    boolean;

  evaluation_allowed?:
    boolean;

  evaluation_bypass_granted?:
    boolean;

  evaluation_completed?:
    boolean;

  evaluation_id?:
    number | null;

  spin_code?:
    string | null;

  wheel_spun?:
    boolean;

  message?:
    string;
}


interface EvaluationSubmitResponse {
  question_id?: number;
  errors?: Record<string, string[]>;
  success?:
    boolean;

  evaluation_completed?:
    boolean;

  evaluation_id?:
    number;

  participant_id?:
    number;

  spin_code?:
    string | null;

  wheel_spun?:
    boolean;

  message?:
    string;
}


@Component({
  selector:
    'app-evaluation',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule
  ],

  templateUrl:
    './evaluation.html',

  styleUrls: [
    './evaluation.scss'
  ]
})
export class Evaluation
  implements OnInit {

  participantId =
    signal(
      ''
    );


  participantCode =
    signal(
      ''
    );


  participantName =
    signal(
      'RSTW Guest'
    );


  /*
  |--------------------------------------------------------------------------
  | PERSONAL INFORMATION
  |--------------------------------------------------------------------------
  */

  personalName =
    signal(
      ''
    );


  affiliation =
    signal(
      ''
    );


  contactNumber =
    signal(
      ''
    );


  privacyConsent =
    signal(
      false
    );


  affiliationOptions =
    signal<string[]>([
      'Government',
      'Private Sector',
      'Academia',
      'Non-Profit / NGO',
      'Individual',
      'Other'
    ]);


  /*
  |--------------------------------------------------------------------------
  | EVALUATION
  |--------------------------------------------------------------------------
  */

  questions =
    signal<
      EvaluationQuestion[]
    >(
      []
    );


  otherText: Record<number, string> = {};
  remarks: Record<number, string> = {};
  affiliationOther = signal('');
  visibleOptions: Record<number, string[]> = {};
  sectionOneQuestions = computed(() => this.questions().filter(q => q.sort_order <= 3));
  sectionTwoQuestions = computed(() => this.questions().filter(q => q.sort_order > 3));

  answers:
    Record<
      number,
      EvaluationAnswerValue
    > =
      {};


  loading =
    signal(
      true
    );


  submitting =
    signal(
      false
    );


  error =
    signal<
      string | null
    >(
      null
    );


  invalidFields = signal<Set<string>>(new Set());


  invalidQuestionIds = signal<Set<number>>(new Set());


  completed =
    signal(
      false
    );


  spinCode =
    signal(
      ''
    );


  wheelSpun =
    signal(
      false
    );


  constructor(
    private router:
      Router
  ) {
  }


  /** Answers already typed stay in place; only reload when nothing was loaded yet. */
  @HostListener('window:system-resumed')
  onSystemResumed(): void {
    if (this.questions().length === 0) void this.loadStatusAndQuestions();
  }


  async ngOnInit():
    Promise<void> {

    const id =
      localStorage.getItem(
        'participant_id'
      );


    if (!id) {

      await this.router.navigate([
        '/'
      ]);

      return;
    }


    this.participantId.set(
      id
    );


    this.participantCode.set(

      localStorage.getItem(
        'participant_code'
      )
      ||
      ''
    );


    this.participantName.set(

      localStorage.getItem(
        'participant_name'
      )
      ||
      'RSTW Guest'
    );


    await this.loadStatusAndQuestions();
  }


  /*
  |--------------------------------------------------------------------------
  | LOAD STATUS + QUESTIONS
  |--------------------------------------------------------------------------
  */

  async loadStatusAndQuestions():
    Promise<void> {

    this.loading.set(
      true
    );


    this.error.set(
      null
    );


    try {

      const statusResponse =
        await participantFetch(

          `${API_BASE}/participants/${this.participantId()}/evaluation/status`,

          {
            headers: participantSessionHeaders({
              Accept:
                'application/json'
            })
          }
        );


      const status:
        EvaluationStatusResponse =
          await statusResponse.json();


      if (
        !statusResponse.ok
      ) {

        this.error.set(

          status.message

          ||
          'Unable to check evaluation status.'
        );

        return;
      }


      /*
       * Bingo must be complete.
       */
      if (
        !(status.evaluation_allowed ?? status.bingo_complete)
      ) {

        this.error.set(
          'Complete your Bingo card first before answering the evaluation.'
        );

        return;
      }


      /*
       * Returning participant who already
       * submitted the evaluation.
       */
      if (
        status
          .evaluation_completed
      ) {

        this.completed.set(
          true
        );


        this.spinCode.set(
          String(
            status.spin_code
            ||
            ''
          )
        );


        this.wheelSpun.set(
          Boolean(
            status.wheel_spun
          )
        );


        return;
      }


      const response =
        await participantFetch(

          `${API_BASE}/participants/${this.participantId()}/evaluation/questions`,

          {
            headers: participantSessionHeaders({
              Accept:
                'application/json'
            })
          }
        );


      const data:
        EvaluationQuestionsResponse =
          await response.json();


      if (
        !response.ok
      ) {

        this.error.set(

          data.message

          ||
          'Unable to load evaluation questions.'
        );

        return;
      }


      const loadedQuestions =
        Array.isArray(
          data.questions
        )

          ?

          data.questions.map(
            (
              question
            ) => ({
              ...question,
              required: question.required || this.isEvaluationRatingQuestion(question),

              sort_order:
                Number(
                  question.sort_order
                  ??
                  0
                )
            })
          )

          :

          [];


      loadedQuestions.sort(
        (
          a,
          b
        ) => {

          if (
            a.sort_order
            !==
            b.sort_order
          ) {

            return (
              a.sort_order
              -
              b.sort_order
            );
          }


          return (
            a.id
            -
            b.id
          );
        }
      );


      this.questions.set(
        loadedQuestions
      );
      this.refreshOptions();


      /*
       * Affiliation choices from Backend.
       */
      if (
        Array.isArray(
          data
            .affiliation_options
        )
        &&
        data
          .affiliation_options
          .length
        >
        0
      ) {

        this.affiliationOptions.set(
          data
            .affiliation_options
        );
      }


      /*
       * Existing participant information.
       */
      const backendName =
        String(
          data
            .participant
            ?.name
          ||
          ''
        )
          .trim();


      const localName =
        String(
          localStorage.getItem(
            'participant_name'
          )
          ||
          ''
        )
          .trim();


      this.personalName.set(

        backendName

        ||

        (
          localName
          &&
          localName
          !==
          'RSTW Guest'

            ?
            localName

            :
            ''
        )
      );


      const backendAffiliation =
        String(
          data
            .participant
            ?.affiliation
          ||
          ''
        )
          .trim();


      this.affiliation.set(

        this
          .affiliationOptions()
          .includes(
            backendAffiliation
          )

          ?
          backendAffiliation

          :
          ''
      );


      this.contactNumber.set(

        String(
          data
            .participant
            ?.contact_number
          ||
          ''
        )
          .replace(
            /\D/g,
            ''
          )
          .slice(
            0,
            11
          )
      );

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.error.set(
        'Network error while loading the evaluation.'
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
  | SECTIONS
  |--------------------------------------------------------------------------
  |
  | 1–3:
  | Visit Information
  |
  | 4+:
  | Event Evaluation
  |
  */

  /*
  |--------------------------------------------------------------------------
  | SINGLE ANSWER
  |--------------------------------------------------------------------------
  */

  answerFor(
    id:
      number
  ):
    string {

    const value =
      this.answers[
        id
      ];


    return (
      typeof value
      ===
      'string'
    )

      ?
      value

      :
      '';
  }


  isNoOption(
    option:
      string
  ):
    boolean {

    return /\bno\b/i.test(
      option
    );
  }


  setAnswer(
    id:
      number,

    value:
      string
  ):
    void {

    this.answers[id] = value;
    this.answerChanged(id);
  }


  /*
  |--------------------------------------------------------------------------
  | MULTIPLE ANSWERS
  |--------------------------------------------------------------------------
  */

  multiAnswerFor(
    id:
      number
  ):
    string[] {

    const value =
      this.answers[
        id
      ];


    return Array.isArray(
      value
    )

      ?
      value

      :
      [];
  }


  toggleMultiAnswer(
    id:
      number,

    option:
      string,

    checked:
      boolean
  ):
    void {

    const current =
      new Set(
        this.multiAnswerFor(
          id
        )
      );


    if (
      checked
    ) {

      current.add(
        option
      );

    }
    else {

      current.delete(
        option
      );
    }


    this.answers[id] = Array.from(current);
    this.answerChanged(id);
  }


  isMultiSelected(
    id:
      number,

    option:
      string
  ):
    boolean {

    return this
      .multiAnswerFor(
        id
      )
      .includes(
        option
      );
  }


  /*
  |--------------------------------------------------------------------------
  | VALIDATION
  |--------------------------------------------------------------------------
  */

  optionsFor(question: EvaluationQuestion): string[] {
    return this.visibleOptions[question.id] ?? [];
  }

  private refreshOptions(): void {
    const options: Record<number, string[]> = {};
    for (const question of this.questions()) {
      const base = question.date_question_id
        ? question.programs_by_date?.[this.answerFor(question.date_question_id)] ?? []
        : question.options ?? [];
      options[question.id] = !question.date_question_id && question.allow_other && !base.some(value => /^others?\b/i.test(value.trim()))
        ? [...base, 'Others'] : base;
    }
    this.visibleOptions = options;
  }

  needsOther(question: EvaluationQuestion): boolean {
    if (!['choice', 'multi_choice'].includes(question.type)) return false;
    const value = this.answers[question.id];
    return (Array.isArray(value) ? value : [value ?? '']).some(option => /^others?\b/i.test(option.trim()));
  }

  private isEvaluationRatingQuestion(question: EvaluationQuestion): boolean {
    if (question.type === 'rating') return true;
    if (question.type !== 'choice') return false;
    const scale = new Set(['outstanding', 'very satisfactory', 'satisfactory', 'needs improvement', 'poor']);
    const options = question.options ?? [];
    return options.length >= 3 && options.every(option => scale.has(option.trim().toLowerCase()));
  }

  needsRemarks(question: EvaluationQuestion): boolean {
    const value = this.answers[question.id];
    return (question.type === 'rating' && ['1', '2'].includes(String(value))) ||
      (['choice', 'multi_choice'].includes(question.type) &&
      (Array.isArray(value) ? value : [value ?? '']).some(option => ['needs improvement', 'poor'].includes(option.trim().toLowerCase())));
  }

  updateAffiliation(value: string): void {
    this.affiliation.set(value);
    if (value !== 'Other') this.affiliationOther.set('');
  }

  private clearDetails(question: EvaluationQuestion): void {
    if (!this.needsOther(question)) delete this.otherText[question.id];
    if (!this.needsRemarks(question)) delete this.remarks[question.id];
  }

  private answerChanged(id: number): void {
    const question = this.questions().find(q => q.id === id);
    if (question) this.clearDetails(question);
    if (this.questions().some(q => q.date_question_id === id)) {
      this.refreshOptions();
      for (const dependent of this.questions().filter(q => q.date_question_id === id)) {
        const allowed = this.optionsFor(dependent);
        const value = this.answers[dependent.id];
        this.answers[dependent.id] = Array.isArray(value)
          ? value.filter(option => allowed.includes(option))
          : allowed.includes(value ?? '') ? value : '';
        this.clearDetails(dependent);
      }
    }
    const invalid = new Set(this.invalidQuestionIds());
    invalid.delete(id);
    this.invalidQuestionIds.set(invalid);
  }

  private hasAnswer(
    question:
      EvaluationQuestion
  ):
    boolean {

    const value =
      this.answers[
        question.id
      ];


    if (
      Array.isArray(
        value
      )
    ) {

      return value.some(
        (
          item
        ) =>
          String(
            item
          )
            .trim()
          !==
          ''
      );
    }


    return String(
      value
      ??
      ''
    )
      .trim()
    !==
    '';
  }


  /*
  |--------------------------------------------------------------------------
  | CONTACT NUMBER
  |--------------------------------------------------------------------------
  */

  updateContactNumber(
    value: string
  ):
    void {

    this.contactNumber.set(
      String(value || '')
        .replace(/\D/g, '')
        .slice(0, 11)
    );
  }


  /*
  |--------------------------------------------------------------------------
  | SUBMIT
  |--------------------------------------------------------------------------
  */

  async submit():
    Promise<void> {

    if (
      this.submitting()
    ) {

      return;
    }


    this.invalidFields.set(new Set());
    this.invalidQuestionIds.set(new Set());


    if (!this.affiliation()) {

      this.invalidFields.set(new Set(['affiliation']));

      this.error.set(
        'Please select your affiliation.'
      );

      this.focusRequiredField('evaluation-affiliation');


      return;
    }


    if (this.affiliation() === 'Other' && !this.affiliationOther().trim()) {
      this.invalidFields.set(new Set(['affiliation_other']));
      this.error.set('Please specify your affiliation.');
      this.focusRequiredField('evaluation-affiliation-other');
      return;
    }

    // Optional, but a number that is entered must be a complete 11-digit mobile number.
    const contact = this.contactNumber().trim();
    if (contact !== '' && !/^\d{11}$/.test(contact)) {

      this.invalidFields.set(new Set(['contact']));

      this.error.set(
        'Contact number must contain exactly 11 digits, or leave it blank.'
      );

      this.focusRequiredField('evaluation-contact');


      return;
    }


    /*
     * Data Privacy consent is mandatory.
     */
    if (
      !this.privacyConsent()
    ) {

      this.invalidFields.set(new Set(['privacy']));

      this.error.set(
        'Please confirm the Data Privacy consent before submitting the evaluation.'
      );


      this.focusRequiredField('evaluation-privacy');

      return;
    }


    /*
     * Dynamic required-question validation.
     */
    for (
      const question
      of
      this.questions()
    ) {

      const detailMissing = (this.needsOther(question) && !this.otherText[question.id]?.trim()) ||
        (this.needsRemarks(question) && !this.remarks[question.id]?.trim());
      if (detailMissing) {
        this.invalidQuestionIds.set(new Set([question.id]));
        this.error.set(`Please complete the required details for: ${question.question}`);
        this.focusQuestion(question.id);
        return;
      }
      if (question.date_question_id && this.hasAnswer(question)) {
        const value = this.answers[question.id];
        if (!(Array.isArray(value) ? value : [value]).every(option => this.optionsFor(question).includes(option))) {
          this.invalidQuestionIds.set(new Set([question.id]));
          this.error.set('Select a program scheduled for your date of visit.');
          this.focusQuestion(question.id);
          return;
        }
      }
      if (
        question.required
        &&
        !this.hasAnswer(
          question
        )
      ) {

        this.invalidQuestionIds.set(new Set([question.id]));

        this.error.set(
          `Please answer: ${question.question}`
        );

        this.focusQuestion(question.id);


        return;
      }
    }


    this.submitting.set(
      true
    );


    this.error.set(
      null
    );


    try {

      const response =
        await participantFetch(

          `${API_BASE}/participants/${this.participantId()}/evaluation`,

          {
            method:
              'POST',

            headers: participantSessionHeaders({
              'Content-Type':
                'application/json',

              Accept:
                'application/json'
            }),

            body:
              JSON.stringify({
                privacy_consent:
                  this
                    .privacyConsent(),

                personal_information: {
                  affiliation_other: this.affiliation() === 'Other' ? this.affiliationOther().trim() : null,
                  name:
                    this
                      .personalName()
                      .trim()
                    ||
                    null,

                  affiliation:
                    this
                      .affiliation()
                    ||
                    null,

                  contact_number:
                    this
                      .contactNumber()
                      .trim()
                    ||
                    null
                },

                answers:
                  this
                    .questions()
                    .map(
                      (
                        question
                      ) => ({
                        question_id:
                          question.id,
                        other_text: this.needsOther(question) ? this.otherText[question.id]?.trim() : null,
                        remarks: this.needsRemarks(question) ? this.remarks[question.id]?.trim() : null,

                        answer:
                          this.answers[
                            question.id
                          ]
                          ??
                          (
                            question.type
                            ===
                            'multi_choice'

                              ?
                              []

                              :
                              ''
                          )
                      })
                    )
              })
          }
        );


      const data:
        EvaluationSubmitResponse =
          await response.json();


      if (!response.ok) {
        if (data.question_id) this.invalidQuestionIds.set(new Set([data.question_id]));
        this.error.set(Object.values(data.errors ?? {}).flat()[0] || data.message || 'Unable to submit evaluation.');

        return;
      }


      /*
       * Update participant name used by Bingo
       * if Name was entered in Evaluation.
       */
      const submittedName =
        this
          .personalName()
          .trim();


      if (
        submittedName
      ) {

        this.participantName.set(
          submittedName
        );


        localStorage.setItem(
          'participant_name',
          submittedName
        );
      }


      this.completed.set(
        true
      );


      this.spinCode.set(
        String(
          data.spin_code
          ||
          ''
        )
      );


      this.wheelSpun.set(
        Boolean(
          data.wheel_spun
        )
      );


      window.scrollTo({
        top:
          0,

        behavior:
          'smooth'
      });

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.error.set(
        'Network error while submitting the evaluation.'
      );

    }
    finally {

      this.submitting.set(
        false
      );
    }
  }

  private focusQuestion(questionId: number): void {
    const card = document.getElementById(`evaluation-question-${questionId}`);
    card?.scrollIntoView({
      behavior: 'smooth',
      block: 'center'
    });
    card?.querySelector<HTMLElement>('input, select, textarea, button')?.focus({ preventScroll: true });
  }

  private focusRequiredField(fieldId: string): void {
    const field = document.getElementById(fieldId);
    field?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    const control = field?.matches('input, select, textarea, button')
      ? field
      : field?.querySelector<HTMLElement>('input, select, textarea, button');
    (control ?? field)?.focus({ preventScroll: true });
  }


  /*
  |--------------------------------------------------------------------------
  | PROCEED TO SPIN
  |--------------------------------------------------------------------------
  */

  async proceedToSpin():
    Promise<void> {

    if (
      !this.spinCode()
    ) {

      this.error.set(
        'Spin the Wheel code is not available yet. Please refresh and try again.'
      );


      return;
    }


    await this.router.navigate(
      [
        '/spin'
      ],
      {
        queryParams: {
          code:
            this.spinCode()
        }
      }
    );
  }


  /*
  |--------------------------------------------------------------------------
  | BACK TO BINGO
  |--------------------------------------------------------------------------
  */

  async backToBingo():
    Promise<void> {

    if (
      localStorage.getItem('participation_mode')
      ===
      'plan_b'
    ) {
      await this.router.navigate(['/evaluation/plan-b']);
      return;
    }

    await this.router.navigate([
      '/bingo'
    ]);
  }
}
