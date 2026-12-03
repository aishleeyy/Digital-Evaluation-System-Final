import { Component, HostListener, OnInit, OnDestroy, computed, signal, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { environment } from '../../../environments/environment';

import { EventSetupLock } from '../../core/event-setup-lock';

const API_BASE = environment.apiBaseUrl;

interface SystemLaunchIssue {
    code: string;
    section: string;
    message: string;
    route: string;
}

interface NewDayPlan {
    event_date: string;
    day_number: number;
    copy_source: {
        type: 'day' | 'unassigned';
        day_number: number | null;
        event_date: string | null;
        prize_count: number;
    } | null;
    default_choice: 'copy' | 'empty';
}

interface SystemLaunchStatus {
    event_id: number | null;
    is_live: boolean;
    status: 'LIVE' | 'NOT LIVE' | 'STOPPED';
    launched_at: string | null;
    launched_by: {
        id: number;
        name: string;
    } | null;
    stopped_at?: string | null;
    stopped_by?: {
        id: number;
        name: string;
    } | null;
    reopened_at?: string | null;
    reopened_by?: {
        id: number;
        name: string;
    } | null;
    shutdown_batch_id?: string | null;
    stopped_automatically?: boolean;
    stopped_event_day?: {
        id: number;
        day_number: number;
        event_date: string;
    } | null;
}

@Component({
    selector: 'app-admin-dashboard',
    standalone: true,
    imports: [CommonModule, FormsModule, RouterOutlet, RouterLink, RouterLinkActive],
    templateUrl: './dashboard.html',
    styleUrls: ['./dashboard.scss']
})
export class AdminDashboard implements OnInit, OnDestroy {
    private readonly setupLock = inject(EventSetupLock);
    pageEntering = true;
    readonly sidebarHidden = signal(window.innerWidth <= 820);
    readonly pageTitle = signal('Admin Overview');
    readonly admin = signal<{ name: string; email: string } | null>(null);
    readonly adminInitials = computed(() => this.admin()?.name.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join('').toUpperCase() || 'A');
    private statusTimer?: ReturnType<typeof setInterval>;

    toggleSidebar(): void { this.sidebarHidden.update(hidden => !hidden); }

    @HostListener('document:keydown.escape')
    closeMobileSidebar(): void {
        if (window.innerWidth <= 820) this.sidebarHidden.set(true);
    }

    ngOnDestroy(): void {
        clearInterval(this.statusTimer);
    }

    private async loadAdmin(): Promise<void> {
        try {
            const response = await fetch(`${API_BASE}/admin/me`, { headers: this.authHeaders() });
            if (response.ok) this.admin.set(await response.json());
        } catch { this.admin.set(null); }
    }
    private activeRouteComponent: unknown = null;

    readonly systemLaunchStatus = signal<SystemLaunchStatus | null>(null);
    readonly todayInManila = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
    /** Launch only opens today's Event Day, so a stop on an earlier date cannot simply be resumed. */
    readonly stoppedDayIsPast = computed(() => {
        const day = this.systemLaunchStatus()?.stopped_event_day;
        return this.systemLaunchStatus()?.status === 'STOPPED' && !!day && day.event_date < this.todayInManila;
    });
    readonly systemLaunchLoading = signal(true);
    readonly systemLaunchBusy = signal(false);
    readonly systemLaunchIssues = signal<SystemLaunchIssue[]>([]);
    readonly systemLaunchMessage = signal<string | null>(null);
    readonly systemLaunchSuccess = signal<string | null>(null);
    readonly launchDialogOpen = signal(false);
    readonly launchPasswordError = signal<string | null>(null);
    readonly stopDialogOpen = signal(false);
    readonly stopPasswordError = signal<string | null>(null);

    launchPassword = '';
    newDayPrizes: 'copy' | 'empty' = 'copy';
    readonly newDayPlan = signal<NewDayPlan | null>(null);
    stopPassword = '';

    constructor(private router: Router) { }

    ngOnInit(): void {
        void this.loadSystemLaunchStatus();
        void this.loadAdmin();
        this.statusTimer = setInterval(() => {
            if (!document.hidden) void this.loadSystemLaunchStatus(false);
        }, 15000);
    }

    @HostListener('window:system-status-changed')
    onSystemStatusChanged(): void {
        this.systemLaunchSuccess.set(null);
        this.systemLaunchMessage.set(null);
        void this.loadSystemLaunchStatus();
    }

    onRouteActivated(component: unknown): void {
        this.closeMobileSidebar();
        this.activeRouteComponent = component;
        this.pageTitle.set(this.titleForRoute(this.router.url));
        this.pageEntering = false;
        requestAnimationFrame(() => {
            requestAnimationFrame(() => this.pageEntering = true);
        });
    }

    private titleForRoute(url: string): string {
        const route = url.split(/[?#]/, 1)[0].replace(/\/$/, '');
        const titles: Record<string, string> = {
            '/admin/overview': 'Admin Overview',
            '/admin/participants': 'Participants',
            '/admin/manual-cards': 'Manual Card',
            '/admin/booths': 'Booths',
            '/admin/event-days': 'Event Days',
            '/admin/evaluations': 'Evaluations',
            '/admin/prizes': 'Prizes & Wheel',
            '/admin/reports': 'Reports',
            '/admin/archives': 'Archived Records',
            '/admin/settings': 'Settings'
        };
        return titles[route] ?? 'Admin Overview';
    }

    logout(): void {
        localStorage.removeItem('admin_token');
        this.router.navigate(['/admin/login']);
    }

    async prepareSystemLaunch(): Promise<void> {
        if (
            this.systemLaunchBusy()
            || this.systemLaunchStatus()?.status === 'LIVE'
        ) {
            return;
        }

        this.systemLaunchBusy.set(true);
        this.systemLaunchIssues.set([]);
        this.systemLaunchMessage.set(null);
        this.systemLaunchSuccess.set(null);

        try {
            const response = await fetch(
                `${API_BASE}/admin/system-launch/validate`,
                {
                    method: 'POST',
                    headers: this.authHeaders()
                }
            );

            const data = await this.readJson(response);

            if (response.ok && data.ready === true) {
                this.newDayPlan.set(data.new_day ?? null);
                this.newDayPrizes = data.new_day?.default_choice ?? 'copy';
                this.launchPassword = '';
                this.launchPasswordError.set(null);
                this.launchDialogOpen.set(true);
                return;
            }

            if (data.status) {
                this.systemLaunchStatus.set(data.status);
                await this.setupLock.refresh();
            }

            this.systemLaunchIssues.set(
                Array.isArray(data.issues)
                    ? data.issues
                    : []
            );

            this.systemLaunchMessage.set(
                data.message
                ?? 'System launch validation could not be completed.'
            );
        }
        catch (error) {
            console.error('System launch validation failed:', error);
            this.systemLaunchMessage.set(
                'Unable to validate the system configuration. Please try again.'
            );
        }
        finally {
            this.systemLaunchBusy.set(false);
        }
    }

    openStopDialog(): void {
        if (this.systemLaunchBusy()) {
            return;
        }

        this.stopPassword = '';
        this.stopPasswordError.set(null);
        this.stopDialogOpen.set(true);
    }

    closeStopDialog(): void {
        if (this.systemLaunchBusy()) {
            return;
        }

        this.stopDialogOpen.set(false);
        this.stopPassword = '';
        this.stopPasswordError.set(null);
    }

    async confirmStopSystem(): Promise<void> {
        if (!this.stopDialogOpen() || this.systemLaunchBusy()) {
            return;
        }

        if (!this.stopPassword.trim()) {
            this.stopPasswordError.set(
                'Enter your admin password to continue.'
            );
            return;
        }

        this.systemLaunchBusy.set(true);
        this.stopPasswordError.set(null);
        this.systemLaunchMessage.set(null);
        this.systemLaunchSuccess.set(null);

        try {
            const response = await fetch(
                `${API_BASE}/admin/system-launch/stop`,
                {
                    method: 'POST',
                    headers: this.authHeaders(true),
                    body: JSON.stringify({
                        password: this.stopPassword
                    })
                }
            );

            const data = await this.readJson(response);

            if (!response.ok) {
                if (data.status) {
                    this.systemLaunchStatus.set(data.status);
                await this.setupLock.refresh();
                }

                this.stopPasswordError.set(
                    data.errors?.password?.[0]
                    ?? data.message
                    ?? 'The system status could not be changed.'
                );
                return;
            }

            this.systemLaunchStatus.set(data.status);
                await this.setupLock.refresh();
            this.systemLaunchSuccess.set(
                data.detail ?? data.message
            );
            this.stopDialogOpen.set(false);
            this.stopPassword = '';
            await this.refreshEventDayControl();
        }
        catch (error) {
            console.error('System lifecycle action failed:', error);
            this.stopPasswordError.set(
                'Unable to update the system status. Please try again.'
            );
        }
        finally {
            this.systemLaunchBusy.set(false);
        }
    }

    closeLaunchDialog(): void {
        if (this.systemLaunchBusy()) {
            return;
        }

        this.launchDialogOpen.set(false);
        this.launchPasswordError.set(null);
        this.launchPassword = '';
    }

    async confirmSystemLaunch(): Promise<void> {
        if (this.systemLaunchBusy()) {
            return;
        }

        if (!this.launchPassword.trim()) {
            this.launchPasswordError.set(
                'Enter your admin password to continue.'
            );
            return;
        }

        this.systemLaunchBusy.set(true);
        this.launchPasswordError.set(null);

        try {
            const response = await fetch(
                `${API_BASE}/admin/system-launch`,
                {
                    method: 'POST',
                    headers: this.authHeaders(true),
                    body: JSON.stringify({
                        password: this.launchPassword,
                        ...(this.newDayPlan() ? { new_day_prizes: this.newDayPrizes } : {})
                    })
                }
            );

            const data = await this.readJson(response);

            if (!response.ok) {
                if (Array.isArray(data.issues) && data.issues.length > 0) {
                    this.systemLaunchIssues.set(data.issues);
                    this.systemLaunchMessage.set(data.message ?? null);
                    this.launchDialogOpen.set(false);
                    this.launchPassword = '';
                    return;
                }

                if (data.status) {
                    this.systemLaunchStatus.set(data.status);
                await this.setupLock.refresh();
                    this.launchDialogOpen.set(false);
                    this.launchPassword = '';
                }

                this.launchPasswordError.set(
                    data.errors?.password?.[0]
                    ?? data.message
                    ?? 'System launch failed.'
                );
                return;
            }

            this.systemLaunchStatus.set(data.status);
                await this.setupLock.refresh();
            this.systemLaunchIssues.set([]);
            this.systemLaunchMessage.set(null);
            this.systemLaunchSuccess.set(
                data.detail
                ?? 'The system has been successfully launched.'
            );
            this.launchDialogOpen.set(false);
            this.launchPassword = '';

            await this.refreshEventDayControl();
        }
        catch (error) {
            console.error('System launch failed:', error);
            this.launchPasswordError.set(
                'Unable to launch the system. Please try again.'
            );
        }
        finally {
            this.systemLaunchBusy.set(false);
        }
    }

    private async loadSystemLaunchStatus(showLoading = true): Promise<void> {
        if (showLoading) this.systemLaunchLoading.set(true);

        try {
            const response = await fetch(
                `${API_BASE}/admin/system-launch/status`,
                {
                    headers: this.authHeaders()
                }
            );

            const data = await this.readJson(response);

            if (response.ok) {
                this.systemLaunchStatus.set(data);
                await this.setupLock.refresh();
            }
            else {
                this.systemLaunchMessage.set(
                    data.message
                    ?? 'Unable to load the system launch status.'
                );
            }
        }
        catch (error) {
            console.error('System launch status failed:', error);
            this.systemLaunchMessage.set(
                'Unable to load the system launch status.'
            );
        }
        finally {
            this.systemLaunchLoading.set(false);
        }
    }

    private authHeaders(json = false): HeadersInit {
        const headers: Record<string, string> = {
            Authorization:
                `Bearer ${localStorage.getItem('admin_token') ?? ''}`,
            Accept: 'application/json'
        };

        if (json) {
            headers['Content-Type'] = 'application/json';
        }

        return headers;
    }

    private async refreshEventDayControl(): Promise<void> {
        if (!this.router.url.startsWith('/admin/event-days')) {
            return;
        }

        const component = this.activeRouteComponent as {
            load?: () => Promise<void> | void;
        } | null;

        if (typeof component?.load === 'function') {
            await component.load();
        }
    }

    private async readJson(response: Response): Promise<any> {
        try {
            return await response.json();
        }
        catch {
            return {};
        }
    }
}
