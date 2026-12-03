import { Routes } from '@angular/router';


// Admin
import { adminAuthGuard } from './admin/auth.guard';

export const routes: Routes = [

    // Participant
    {
        path: '',
        loadComponent: () => import('./welcome/welcome').then(m => m.Welcome),
    },

    {
        path: 'welcome',
        loadComponent: () => import('./welcome/welcome').then(m => m.Welcome),
    },

    {
        path: 'bingo',
        loadComponent: () => import('./bingo/bingo').then(m => m.Bingo),
    },

    {
        path: 'evaluation/plan-b',
        loadComponent: () => import('./plan-b-welcome/plan-b-welcome').then(m => m.PlanBWelcome),
    },

    {
        path: 'evaluation',
        loadComponent: () => import('./evaluation/evaluation').then(m => m.Evaluation),
    },

    {
        path: 'spin',
        loadComponent: () => import('./spin/spin').then(m => m.Spin),
    },


    // Admin Login
    {
        path: 'admin/login',
        loadComponent: () => import('./admin/login/login').then(m => m.AdminLogin),
    },


    // Admin Dashboard
    {
        path: 'admin',

        loadComponent: () => import('./admin/dashboard/dashboard').then(m => m.AdminDashboard),

        canActivate: [
            adminAuthGuard,
        ],

        children: [

            {
                path: '',
                redirectTo: 'overview',
                pathMatch: 'full',
            },

            {
                path: 'overview',
                loadComponent: () => import('./admin/overview/overview').then(m => m.Overview),
            },

            {
                path: 'participants',
                loadComponent: () => import('./admin/participants/participants').then(m => m.Participants),
            },

            {
                path: 'manual-cards',
                loadComponent: () => import('./admin/manual-cards/manual-cards').then(m => m.ManualCards),
            },

            {
                path: 'booths',
                loadComponent: () => import('./admin/booths/booths').then(m => m.Booths),
            },

            {
                path: 'event-days',
                loadComponent: () => import('./admin/event-days/event-days').then(m => m.EventDays),
            },

            {
                path: 'evaluations',
                loadComponent: () => import('./admin/evaluations/evaluations').then(m => m.Evaluations),
            },

            {
                path: 'prizes',
                loadComponent: () => import('./admin/prizes/prizes').then(m => m.Prizes),
            },

            {
                path: 'reports',
                loadComponent: () => import('./admin/reports/reports').then(m => m.Reports),
            },

            {
                path: 'archives',
                loadComponent: () => import('./admin/archives/archives').then(m => m.Archives),
            },

            {
                path: 'settings',
                loadComponent: () => import('./admin/settings/settings').then(m => m.Settings),
            },
        ],
    },


    // Fallback
    {
        path: '**',
        redirectTo: '',
    },
];
