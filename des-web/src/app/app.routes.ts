import { Routes } from '@angular/router';

import { Welcome } from './welcome/welcome';
import { Bingo } from './bingo/bingo';
import { Evaluation } from './evaluation/evaluation';
import { Spin } from './spin/spin';
import { PlanBWelcome } from './plan-b-welcome/plan-b-welcome';

// Admin
import { adminAuthGuard } from './admin/auth.guard';
import { AdminLogin } from './admin/login/login';
import { AdminDashboard } from './admin/dashboard/dashboard';
import { Overview } from './admin/overview/overview';
import { Participants } from './admin/participants/participants';
import { ManualCards } from './admin/manual-cards/manual-cards';
import { Booths } from './admin/booths/booths';
import { EventDays } from './admin/event-days/event-days';
import { Evaluations } from './admin/evaluations/evaluations';
import { Prizes } from './admin/prizes/prizes';
import { Reports } from './admin/reports/reports';
import { Settings } from './admin/settings/settings';

export const routes: Routes = [

    // Participant
    {
        path: '',
        component: Welcome,
    },

    {
        path: 'welcome',
        component: Welcome,
    },

    {
        path: 'bingo',
        component: Bingo,
    },

    {
        path: 'evaluation/plan-b',
        component: PlanBWelcome,
    },

    {
        path: 'evaluation',
        component: Evaluation,
    },

    {
        path: 'spin',
        component: Spin,
    },


    // Admin Login
    {
        path: 'admin/login',
        component: AdminLogin,
    },


    // Admin Dashboard
    {
        path: 'admin',

        component: AdminDashboard,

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
                component: Overview,
            },

            {
                path: 'participants',
                component: Participants,
            },

            {
                path: 'manual-cards',
                component: ManualCards,
            },

            {
                path: 'booths',
                component: Booths,
            },

            {
                path: 'event-days',
                component: EventDays,
            },

            {
                path: 'evaluations',
                component: Evaluations,
            },

            {
                path: 'prizes',
                component: Prizes,
            },

            {
                path: 'reports',
                component: Reports,
            },

            {
                path: 'settings',
                component: Settings,
            },
        ],
    },


    // Fallback
    {
        path: '**',
        redirectTo: '',
    },
];
