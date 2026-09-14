import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { Bingo } from './bingo';
import { vi } from 'vitest';

describe('Bingo', () => {
  let component: Bingo;
  let fixture: ComponentFixture<Bingo>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [Bingo],
      providers: [provideRouter([])],
    }).compileComponents();

    fixture = TestBed.createComponent(Bingo);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });

  it('shares an in-flight status request instead of sending overlapping polls', async () => {
    let finish!: () => void;
    const load = vi.spyOn(component as any, 'loadEvaluationStatus').mockImplementation(() => new Promise<void>(resolve => { finish = resolve; }));
    const first = component.refreshEvaluationStatus(true);
    const second = component.refreshEvaluationStatus(true);
    expect(second).toBe(first);
    expect(load).toHaveBeenCalledTimes(1);
    finish();
    await first;
    const third = component.refreshEvaluationStatus(true);
    expect(load).toHaveBeenCalledTimes(2);
    finish();
    await third;
    load.mockRestore();
  });
});
