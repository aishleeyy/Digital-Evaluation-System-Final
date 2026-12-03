import { TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { ManualCards } from './manual-cards';

describe('Manual card prize and contact fields', () => {
  it('switches between configured prizes and a required custom prize', async () => {
    await TestBed.configureTestingModule({ imports: [ManualCards] }).compileComponents();
    const fixture = TestBed.createComponent(ManualCards);
    const component = fixture.componentInstance;
    vi.spyOn(component, 'ngOnInit').mockImplementation(() => {});
    component.prizeOptions.set([{ id: 5, name: 'Bookmark', type: 'actual', is_active: true }]);
    component.selectPrize('5');
    expect(component.prizeName).toBe('Bookmark');
    component.selectPrize('other');
    expect(component.prizeName).toBe('');
    component.cardNumber = 'Card 1';
    component.eventDayId = 1;
    component.adminId = 1;
    await component.saveForm();
    expect(component.errorMessage()).toContain('required');
    component.showForm.set(true);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Specify Prize');
    component.prizeName = 'Custom tote bag';
    component.selectPrize('5');
    expect(component.prizeName).toBe('Bookmark');
    fixture.destroy();
  });

  it('accepts blank contact or 11 digits starting with 09 and rejects malformed numbers', () => {
    TestBed.configureTestingModule({ imports: [ManualCards] });
    const fixture = TestBed.createComponent(ManualCards);
    const component = fixture.componentInstance;
    for (const value of ['', '09123456789']) {
      component.contactNumber = value;
      expect(component.contactNumberInvalid).toBe(false);
    }
    for (const value of ['00999999999999999', '0912345678', '091234567890', '09abcdefghi', '08123456789']) {
      component.contactNumber = value;
      expect(component.contactNumberInvalid).toBe(true);
    }
    fixture.destroy();
  });
});
