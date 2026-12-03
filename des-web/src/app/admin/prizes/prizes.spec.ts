import { TestBed } from '@angular/core/testing';
import { Prizes } from './prizes';

describe('Weighted prize probability preview', () => {
  let component: Prizes;
  beforeEach(() => {
    TestBed.configureTestingModule({});
    component = TestBed.runInInjectionContext(() => new Prizes());
    component.prizes.set([
      { id: 1, event_id: 1, event_day_id: 1, name: '₱500', description: null, type: 'actual',
        initial_inventory: 10, current_inventory: 10, probability_weight: 1, value_tier: 'Grand Prize',
        is_active: true, available: true, claimed: 0, probability_percent: 20 },
      { id: 2, event_id: 1, event_day_id: 1, name: '₱50', description: null, type: 'actual',
        initial_inventory: 10, current_inventory: 10, probability_weight: 4, value_tier: 'Medium Value',
        is_active: true, available: true, claimed: 0, probability_percent: 80 },
    ]);
    component.editingId.set(1);
    component.form = { ...component.prizes()[0], description: '' };
  });
  afterEach(() => component.ngOnDestroy());

  it('recalculates all outcomes before saving a changed weight, inventory or status', () => {
    expect(component.previewChance()).toBe(20);
    component.form.probability_weight = 4;
    expect(component.previewChance()).toBe(50);
    component.form.current_inventory = 5;
    expect(component.previewChance()).toBe(33.3333);
    expect(component.previewProbabilities().reduce((sum, row) => sum + row.probability, 0)).toBe(100);
    component.form.is_active = false;
    expect(component.previewChance()).toBe(0);
    expect(component.previewProbabilities().find(row => row.id === 2)?.probability).toBe(100);
    // Preview must not mutate the saved data.
    expect(component.prizes()[0].probability_weight).toBe(1);
  });

  it('handles zero inventory and an empty eligible pool', () => {
    component.prizes.set([]);
    component.form.current_inventory = 0;
    expect(component.previewChance()).toBe(0);
    expect(component.previewProbabilities().every(row => row.probability === 0)).toBe(true);
  });

  it('applies the requested presets when adding a named prize', () => {
    component.editingId.set(null);
    const names = ['₱500', '₱100', '₱50', '₱20', 'Bookmark', 'Thank You'];
    const weights = names.map(name => { component.setPrizeName(name); return component.form.probability_weight; });
    expect(weights).toEqual([1, 2, 4, 6, 8, 10]);
    expect(component.form.value_tier).toBe('No Prize');
    expect(component.form.type).toBe('thank_you');
  });
});
