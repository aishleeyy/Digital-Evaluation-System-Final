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
  Router
} from '@angular/router';

import {
  environment
} from '../../environments/environment';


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
        await fetch(

          `${API_BASE}/participants/${this.participantId()}/evaluation/status`,

          {
            headers: {
              Accept:
                'application/json'
            }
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
        !status.bingo_complete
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
        await fetch(

          `${API_BASE}/participants/${this.participantId()}/evaluation/questions`,

          {
            headers: {
              Accept:
                'application/json'
            }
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

  sectionOneQuestions():
    EvaluationQuestion[] {

    return this.questions()
      .filter(
        (
          question
        ) =>
          question.sort_order
          <=
          3
      );
  }


  sectionTwoQuestions():
    EvaluationQuestion[] {

    return this.questions()
      .filter(
        (
          question
        ) =>
          question.sort_order
          >
          3
      );
  }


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

    this.answers[
      id
    ] =
      value;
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


    this.answers[
      id
    ] =
      Array.from(
        current
      );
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


    if (!this.affiliation()) {

      this.error.set(
        'Please select your affiliation.'
      );


      return;
    }


    if (!/^\d{11}$/.test(this.contactNumber())) {

      this.error.set(
        'Contact number is required and must contain exactly 11 digits.'
      );


      return;
    }


    /*
     * Data Privacy consent is mandatory.
     */
    if (
      !this.privacyConsent()
    ) {

      this.error.set(
        'Please confirm the Data Privacy consent before submitting the evaluation.'
      );


      window.scrollTo({
        top:
          0,

        behavior:
          'smooth'
      });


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

      if (
        question.required
        &&
        !this.hasAnswer(
          question
        )
      ) {

        this.error.set(
          `Please answer: ${question.question}`
        );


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
        await fetch(

          `${API_BASE}/participants/${this.participantId()}/evaluation`,

          {
            method:
              'POST',

            headers: {
              'Content-Type':
                'application/json',

              Accept:
                'application/json'
            },

            body:
              JSON.stringify({
                privacy_consent:
                  this
                    .privacyConsent(),

                personal_information: {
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


      if (
        !response.ok
      ) {

        this.error.set(

          data.message

          ||
          'Unable to submit evaluation.'
        );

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
