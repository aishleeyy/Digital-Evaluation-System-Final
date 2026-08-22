import { Routes } from '@angular/router';
import { Welcome } from './welcome/welcome';
import { Bingo } from './bingo/bingo';

// Admin imports
import { adminAuthGuard } from './admin/auth.guard';
import { AdminLogin } from './admin/login/login';
import { AdminDashboard } from './admin/dashboard/dashboard';
import { Overview } from './admin/overview/overview';
import { Participants } from './admin/participants/participants';
import { Booths } from './admin/booths/booths';
import { EventDays } from './admin/event-days/event-days';
import { Reports } from './admin/reports/reports';
import { Settings } from './admin/settings/settings';

// NOTE: /evaluation and every /game/* route have been removed. Game and Evaluation are separate,
// already-existing systems (see req #2) -- their local duplicate participant-facing
// implementations (and the now-unrouted admin/evaluations, admin/rewards, admin/comments,
// admin/demographics pages) were deleted rather than left as dead code. The participant flow now
// ends at the Bingo page's "PASSPORT COMPLETE" prize-status card (see req #9); evaluation happens
// separately, coordinated by event staff / the external Evaluation system.

export const routes: Routes = [
    // Participant flow
    { path: '', component: Welcome },
    { path: 'welcome', component: Welcome },
    { path: 'bingo', component: Bingo },

    // Admin flow
    { path: 'admin/login', component: AdminLogin },
    {
        path: 'admin',
        component: AdminDashboard,
        canActivate: [adminAuthGuard],
        children: [
            { path: '', redirectTo: 'overview', pathMatch: 'full' },
            { path: 'overview', component: Overview },
            { path: 'participants', component: Participants },
            { path: 'booths', component: Booths },
            { path: 'event-days', component: EventDays },
            { path: 'reports', component: Reports },
            { path: 'settings', component: Settings }
        ]
    },

    { path: '**', redirectTo: '' }
];
