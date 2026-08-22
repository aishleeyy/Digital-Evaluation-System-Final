import {
  Component,
  signal
} from '@angular/core';

import {
  CommonModule
} from '@angular/common';

import {
  FormsModule
} from '@angular/forms';

import {
  Router
} from '@angular/router';

import {
  environment
} from '../../../environments/environment';


const API_BASE =
  environment.apiBaseUrl;


@Component({
  selector:
    'app-admin-login',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule
  ],

  templateUrl:
    './login.html',

  styleUrls: [
    './login.scss'
  ]
})
export class AdminLogin {

  email =
    signal<string>('');

  password =
    signal<string>('');

  loading =
    signal<boolean>(false);

  errorMessage =
    signal<string | null>(null);


  constructor(
    private router: Router
  ) {
  }


  async onSubmit():
    Promise<void> {

    if (
      !this.email().trim()
      ||
      !this.password()
    ) {

      this.errorMessage.set(
        'Please enter both email and password.'
      );

      return;
    }


    this.loading.set(
      true
    );

    this.errorMessage.set(
      null
    );


    try {

      const response =
        await fetch(
          `${API_BASE}/admin/login`,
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
                email:
                  this.email()
                    .trim(),

                password:
                  this.password()
              })
          }
        );


      const data =
        await response.json();


      if (!response.ok) {

        throw new Error(
          data.message
          ||
          'Invalid email or password.'
        );
      }


      localStorage.setItem(
        'admin_token',
        data.token
      );


      await this.router.navigate([
        '/admin/overview'
      ]);

    } catch (error) {

      this.errorMessage.set(
        error instanceof Error
          ? error.message
          : 'Login failed. Please try again.'
      );

    } finally {

      this.loading.set(
        false
      );
    }
  }
}