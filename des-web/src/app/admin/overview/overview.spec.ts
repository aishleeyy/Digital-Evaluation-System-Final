import { ComponentFixture, TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { Overview } from './overview';

describe('Overview', () => {
    let component: Overview;
    let fixture: ComponentFixture<Overview>;

    beforeEach(async () => {
        await TestBed.configureTestingModule({
            imports: [Overview]
        }).compileComponents();

        fixture = TestBed.createComponent(Overview);
        component = fixture.componentInstance;
        vi.spyOn(component, 'ngOnInit').mockImplementation(() => {});
    });

    afterEach(() => fixture.destroy());

    it('renders real score units and a mean/5 gauge', () => {
        component.centralTendency.set({ evaluation_overall: { count: 25, mean: 4.32, median: 4, modes: [5] },
            booth_visits: { count: 0, mean: null, median: null, modes: [] }, evaluation_ratings: [] });
        fixture.detectChanges();
        const root = fixture.nativeElement as HTMLElement;
        expect(root.querySelector('.evaluation-gauge strong')?.textContent).toBe('4.32');
        expect(parseFloat(root.querySelector('.gauge-value')!.getAttribute('stroke-dasharray')!)).toBeCloseTo(86.4);
    });

    it('renders no responses without invented scores', () => {
        component.centralTendency.set({ evaluation_overall: { count: 0, mean: null, median: null, modes: [] },
            booth_visits: { count: 0, mean: null, median: null, modes: [] }, evaluation_ratings: [] });
        fixture.detectChanges();
        expect(fixture.nativeElement.querySelector('.evaluation-summary').textContent).toContain('No evaluation responses yet');
        expect(fixture.nativeElement.querySelector('.evaluation-gauge strong').textContent).toBe('—');
    });

    it('shows real scan identities and a refresh warning without discarding activity', () => {
        component.loading.set(false);
        component.recentScans.set([{ id: 12, participant_code: 'SCAN01', booth_name: 'Science exhibit', scanned_at: '2026-10-05T09:00:00+08:00' }]);
        fixture.detectChanges();
        const root = fixture.nativeElement as HTMLElement;
        expect(root.querySelector('.journey-feed')?.textContent).toContain('SCAN01');
        expect(root.querySelector('.journey-feed')?.textContent).toContain('Science exhibit');
        component.refreshFailed.set(true);
        fixture.detectChanges();
        expect(root.querySelector('.journey-warning')?.textContent).toContain('Refresh failed');
        expect(root.querySelectorAll('.journey-feed li').length).toBe(1);
    });

    it('should create overview' , () => {
        expect(component).toBeTruthy();
    });
});