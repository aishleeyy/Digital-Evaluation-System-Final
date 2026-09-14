import { Evaluation } from './evaluation';
import { Router } from '@angular/router';

const questions: any[] = [
  { id: 1, question: 'Date', type: 'choice', options: ['October 1', 'October 2', 'October 3'], required: true, sort_order: 1 },
  { id: 2, question: 'Program', type: 'choice', options: ['Opening', 'Conference', 'Closing', 'Shared'], date_question_id: 1, programs_by_date: { 'October 1': ['Opening', 'Shared'], 'October 2': ['Conference', 'Shared'], 'October 3': ['Closing'] }, required: true, sort_order: 2 },
  { id: 3, question: 'Source', type: 'multi_choice', options: ['Social', 'Others'], required: false, sort_order: 3 },
  { id: 4, question: 'Rating', type: 'choice', options: ['Outstanding', 'Needs Improvement', 'Poor'], required: false, sort_order: 4 },
];

describe('Evaluation conditional responses', () => {
  let form: Evaluation;
  beforeEach(() => {
    form = new Evaluation({ navigate: async () => true } as unknown as Router);
    form.questions.set(questions);
    form.setAnswer(1, '');
    form.affiliation.set('Government');
    form.contactNumber.set('09123456789');
    form.privacyConsent.set(true);
  });

  it('filters all three days and clears only invalid program selections', () => {
    expect(form.optionsFor(questions[1])).toEqual([]);
    form.setAnswer(1, 'October 1');
    expect(form.optionsFor(questions[1])).toEqual(['Opening', 'Shared']);
    form.setAnswer(2, 'Opening');
    form.setAnswer(1, 'October 2');
    expect(form.answerFor(2)).toBe('');
    expect(form.optionsFor(questions[1])).toEqual(['Conference', 'Shared']);
    form.setAnswer(2, 'Shared');
    form.setAnswer(1, 'October 1');
    expect(form.answerFor(2)).toBe('Shared');
    form.setAnswer(1, 'October 3');
    expect(form.answerFor(2)).toBe('');
    expect(form.optionsFor(questions[1])).toEqual(['Closing']);
  });

  it('removes irrelevant details on choice and affiliation changes', () => {
    form.toggleMultiAnswer(3, 'Others', true);
    form.otherText[3] = 'Community radio';
    expect(form.needsOther(questions[2])).toBe(true);
    form.toggleMultiAnswer(3, 'Others', false);
    expect(form.otherText[3]).toBeUndefined();
    form.setAnswer(4, 'Poor');
    form.remarks[4] = 'More seating';
    form.setAnswer(4, 'Needs Improvement');
    expect(form.remarks[4]).toBe('More seating');
    form.setAnswer(4, 'Outstanding');
    expect(form.remarks[4]).toBeUndefined();
    form.updateAffiliation('Other');
    form.affiliationOther.set('Test');
    form.updateAffiliation('Government');
    expect(form.affiliationOther()).toBe('');
  });

  it('rejects whitespace-only details even for optional questions', async () => {
    form.setAnswer(1, 'October 1');
    form.setAnswer(2, 'Opening');
    form.toggleMultiAnswer(3, 'Others', true);
    form.otherText[3] = ' \n ';
    await form.submit();
    expect(form.invalidQuestionIds().has(3)).toBe(true);
    form.otherText[3] = 'Radio';
    form.setAnswer(4, 'Needs Improvement');
    form.remarks[4] = ' \t ';
    await form.submit();
    expect(form.invalidQuestionIds().has(4)).toBe(true);
    expect(form.submitting()).toBe(false);
  });

  it('keeps section arrays stable between keystrokes', () => {
    const section = form.sectionOneQuestions();
    form.setAnswer(1, 'October 1');
    expect(form.sectionOneQuestions()).toBe(section);
  });
});
