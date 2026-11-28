import assert from 'node:assert/strict';
import test from 'node:test';
import { missing, shownAnswers, toggleMulti, visible, visibleSteps } from '../lib/health-evaluation.ts';

const form = {
  version: 2, horseName: 'Rolo', complaints: [{ key: 'main', label: 'Belangrijkste klacht', short: 'de belangrijkste klacht', text: 'Mestwater', startSeverity: 7 }],
  steps: [
    { id: 'intro', kind: 'intro', title: 'Welkom' },
    { id: 'general', title: 'Algemeen', questions: [
      { id: 'new_complaint', type: 'choice', label: 'Nieuw?', options: ['Ja', 'Nee'] },
      { id: 'parts', type: 'matrix', label: 'Onderdelen', options: ['Verbeterd', 'Onveranderd'], rows: [{ id: 'energy', label: 'Energie' }, { id: 'rest', label: 'Rust' }] },
    ] },
    { id: 'complaint_main', title: 'Klacht', complaint: 'main', questions: [
      { id: 'main_present', type: 'choice', label: 'Nog aanwezig?', options: ['Ja', 'Nee', 'Af en toe'] },
      { id: 'main_freq', type: 'choice', follow: true, label: 'Hoe vaak?', options: ['Dagelijks'], showIf: { id: 'main_present', notIn: ['Nee'], answered: true } },
      { id: 'main_severity', type: 'scale', label: 'Ernst', showIf: { id: 'main_present', notIn: ['Nee'] } },
      { id: 'main_extra', type: 'text', optional: true, label: 'Toelichting' },
    ] },
    { id: 'new', title: 'Nieuw', showIf: { id: 'new_complaint', in: ['Ja'] }, questions: [{ id: 'new_description', type: 'text', label: 'Wat?' }] },
    { id: 'changes', title: 'Veranderingen', questions: [
      { id: 'changes', type: 'multi', details: true, none: 'Geen van deze', label: 'Veranderingen', options: ['Ander hooi of voer', 'Overig', 'Geen van deze'] },
    ] },
    { id: 'done', kind: 'done', title: 'Klaar' },
  ],
};

test('follow-up questions and steps appear only after their trigger', () => {
  assert.equal(visible(form.steps[2].questions[1].showIf, {}), false, 'how often waits for the first answer');
  assert.equal(visible(form.steps[2].questions[1].showIf, { main_present: 'Af en toe' }), true);
  assert.equal(visible(form.steps[2].questions[1].showIf, { main_present: 'Nee' }), false);
  assert.equal(visible(form.steps[2].questions[2].showIf, {}), true, 'severity shows until the complaint is gone');
  assert.deepEqual(visibleSteps(form, {}).map(s => s.id), ['intro', 'general', 'complaint_main', 'changes', 'done']);
  assert.ok(visibleSteps(form, { new_complaint: 'Ja' }).some(s => s.id === 'new'));
});

test('a step lists what still needs an answer, skipping optional and hidden questions', () => {
  assert.deepEqual(missing(form.steps[2], {}), ['main_present', 'main_severity']);
  assert.deepEqual(missing(form.steps[2], { main_present: 'Nee' }), []);
  assert.deepEqual(missing(form.steps[2], { main_present: 'Ja', main_freq: 'Dagelijks', main_severity: 0 }), [], 'zero is an answer');
  assert.deepEqual(missing(form.steps[1], { new_complaint: 'Nee', parts: { energy: 'Verbeterd' } }), ['parts'], 'every row of a matrix');
  assert.deepEqual(missing(form.steps[4], { changes: ['Overig'] }), ['changes_details']);
  assert.deepEqual(missing(form.steps[4], { changes: ['Overig'], changes_details: { Overig: 'Nieuwe stal' } }), []);
  assert.deepEqual(missing(form.steps[4], { changes: ['Geen van deze'] }), []);
});

test('"none of these" excludes the other options', () => {
  const q = form.steps[4].questions[0];
  assert.deepEqual(toggleMulti(q, ['Overig'], 'Geen van deze'), ['Geen van deze']);
  assert.deepEqual(toggleMulti(q, ['Geen van deze'], 'Overig'), ['Overig']);
  assert.deepEqual(toggleMulti(q, ['Overig', 'Ander hooi of voer'], 'Overig'), ['Ander hooi of voer']);
});

test('answers to questions that are no longer shown are not sent', () => {
  assert.deepEqual(shownAnswers(form, { main_present: 'Nee', main_severity: 8, new_complaint: 'Nee', new_description: 'x' }), { new_complaint: 'Nee', main_present: 'Nee' });
});
