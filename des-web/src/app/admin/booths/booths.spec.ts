import { ComponentFixture, TestBed } from '@angular/core/testing';
import { vi } from 'vitest';

import { EventContextService } from '../../core/event-context';
import { Booths, BoothRow } from './booths';

describe('Booths', () => {
  let component: Booths;
  let fixture: ComponentFixture<Booths>;

  beforeEach(async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(
      new Response(JSON.stringify([]), {
        status: 200,
        headers: { 'Content-Type': 'application/json' }
      })
    ));

    await TestBed.configureTestingModule({
      imports: [Booths],
      providers: [{
        provide: EventContextService,
        useValue: { getActiveEventId: async () => 1 }
      }]
    }).compileComponents();

    fixture = TestBed.createComponent(Booths);
    component = fixture.componentInstance;
    fixture.detectChanges();
    await fixture.whenStable();
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('starts new booth forms with required dropdowns unselected', () => {
    component.openAddModal();

    expect(component.selectedCategory()).toBe('');
    expect(component.selectedZone()).toBe('');
    expect(component.availableZones).toEqual([
      'Centerpiece', 'Zone 1', 'Zone 2', 'Zone 3', 'Zone 4', 'Zone U', 'No Zone'
    ]);
  });

  it('keeps only the server-provided booth page in the table', () => {
    const rows: BoothRow[] = [
      {
        id: 2,
        booth_name: 'Frontlearners',
        booth_number: 'A-04',
        zone: 'Zone 2',
        category: 'confirmed',
        use_custom_logo: false,
        qr_code: 'FRONT',
        status: 'active'
      },
      {
        id: 1,
        booth_name: 'Wild Card Exhibit',
        zone: 'Zone 1',
        category: 'wildcard',
        use_custom_logo: false,
        qr_code: 'WILD',
        status: 'active'
      }
    ];

    component.booths.set(rows);
    component.searchTerm.set('a-04');
    expect(component.filteredBooths().map(booth => booth.id)).toEqual([2, 1]);

    component.searchTerm.set('');
    component.categoryFilter.set('wildcard');
    component.zoneFilter.set('Zone 1');
    expect(component.filteredBooths().map(booth => booth.id)).toEqual([2, 1]);
  });

  it('creates default initials and displays only the QR short code', () => {
    expect(component.boothInitials('Wild Card Exhibit 3')).toBe('WCE3');
    expect(component.boothInitials('SINAG')).toBe('SINAG');
    expect(component.boothInitials('PAGASA')).toBe('PAGASA');
    expect(component.qrShortCode('DOST-RSTW-BOOTH-19-X7BHA')).toBe('X7BHA');
  });
});
