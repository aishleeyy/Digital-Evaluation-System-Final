import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { AdminDashboard } from './dashboard';

describe('AdminDashboard', () => {
    let component: AdminDashboard;
    let fixture: ComponentFixture<AdminDashboard>;

    beforeEach(async () => {
        vi.stubGlobal('fetch', vi.fn(async (url: string) => ({ ok: true, json: async () =>
            url.endsWith('/admin/me') ? { name: 'Test Administrator', email: 'test@example.org' } :
            url.includes('system-launch') ? { status: 'NOT LIVE', launched_at: null } : { setup_locked: false }
        })));
        await TestBed.configureTestingModule({
            imports: [AdminDashboard],
            providers: [provideRouter([])]
        }).compileComponents();

        fixture = TestBed.createComponent(AdminDashboard);
        component = fixture.componentInstance;

    });

    afterEach(() => { fixture.destroy(); vi.unstubAllGlobals(); });

    it('toggles the page navigation', () => {
        component.sidebarHidden.set(false);
        component.toggleSidebar();
        expect(component.sidebarHidden()).toBe(true);
        component.toggleSidebar();
        expect(component.sidebarHidden()).toBe(false);
    });

    it('shows who stopped the system, when, and during which Event Day, with a resume choice', () => {
        component.systemLaunchLoading.set(false);
        component.systemLaunchStatus.set({ event_id: 1, is_live: false, status: 'STOPPED',
            launched_at: '2026-09-23T01:00:00Z', launched_by: null,
            stopped_at: '2026-09-23T02:00:00Z', stopped_by: { id: 2, name: 'Ops Lead' },
            stopped_event_day: { id: 5, day_number: 2, event_date: '2026-09-23' } });
        fixture.detectChanges();
        const root = fixture.nativeElement as HTMLElement;
        const details = root.querySelector('.stopped-details')?.textContent ?? '';
        expect(details).toContain('Ops Lead');
        expect(details).toContain('Day 2');
        expect(details).toContain('Sep 23, 2026');
        expect(root.querySelector('.stopped-choices')?.textContent).toContain('RESUME OPERATIONS');
        expect(root.querySelector('.btn-keep-stopped')?.getAttribute('href')).toBe('/admin/reports');
        expect(root.querySelector('.launch-timer')).toBeNull();
    });

    it('renders authenticated identity, icons, management route and not-live state', async () => {
        fixture.detectChanges();
        await vi.waitFor(() => expect(component.admin()?.name).toBe('Test Administrator'));
        await fixture.whenStable();
        fixture.detectChanges();
        const root = fixture.nativeElement as HTMLElement;
        expect(root.querySelector('.admin-account')?.textContent).toContain('Test Administrator');
        expect(root.querySelector('.admin-account')?.textContent).toContain('test@example.org');
        expect(root.querySelector('.launch-timer')).toBeNull();
        expect(root.querySelector('.system-launch-status')?.textContent).toContain('NOT LIVE');
        expect(root.querySelector('.evaluation-promo')?.getAttribute('href')).toBe('/evaluation/plan-b');
        expect(root.querySelector('.evaluation-promo')?.getAttribute('target')).toBe('_blank');
        expect(root.querySelector('.topbar-navigation')?.textContent).toContain('Admin Overview');
        expect(root.querySelectorAll('.sidebar-nav .nav-icon').length).toBe(10);
        expect(root.querySelectorAll('.sidebar-nav a').length).toBe(10);
        component.sidebarHidden.set(true);
        fixture.detectChanges();
        expect(root.querySelector('.admin-shell')?.classList.contains('sidebar-hidden')).toBe(true);
        expect(root.querySelector('.menu-toggle')?.getAttribute('aria-expanded')).toBe('false');
    });

    it('closes the mobile drawer on Escape', () => {
        const originalWidth = window.innerWidth;
        Object.defineProperty(window, 'innerWidth', { value: 390, configurable: true });
        component.sidebarHidden.set(false);
        component.closeMobileSidebar();
        expect(component.sidebarHidden()).toBe(true);
        Object.defineProperty(window, 'innerWidth', { value: originalWidth, configurable: true });
    });

    it('should create dashboard layout shell'  , () => {
        expect(component).toBeTruthy();
    });
});
