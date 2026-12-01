import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';
import { missing, shownAnswers, toggleMulti, visible, visibleSteps } from '../lib/health-evaluation.ts';
import * as evaluation from '../lib/protocol-evaluation.ts';

const { followUpCountdown } = evaluation;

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

test('the countdown ends at Amsterdam midnight in summer and winter', () => {
  for (const midnight of ['2026-07-10T22:00:00Z', '2026-12-09T23:00:00Z']) {
    const expires = Date.parse(midnight);
    assert.deepEqual(followUpCountdown(midnight, expires - 60 * 60_000), { expired: false, days: 0, hours: 1, minutes: 0 });
    assert.equal(followUpCountdown(midnight, expires - 1).expired, false);
    assert.deepEqual(followUpCountdown(midnight, expires), { expired: true, days: 0, hours: 0, minutes: 0 });
  }
});

test('an open offer schedules a refresh at the exact cutoff and rechecks on app resume', () => {
  const deadline = '2026-07-10T22:00:00Z';
  const expires = Date.parse(deadline);
  let now = expires - 40_000, state, update, resume, cleanup, delay;
  const modules = {
    react: {
      useState: initial => { state = initial(); return [state, value => { state = value; }]; },
      useEffect: effect => { cleanup = effect(); },
    },
    'react-native': { AppState: { addEventListener: (_event, callback) => {
      resume = callback;
      return { remove: () => { resume = undefined; } };
    } } },
  };
  const code = ts.transpileModule(readFileSync(new URL('../hooks/useEvaluationClock.ts', import.meta.url), 'utf8'),
    { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText;
  const exports = {};
  new Function('require', 'exports', 'Date', 'setTimeout', 'clearTimeout', code)(name => modules[name], exports,
    { now: () => now, parse: Date.parse }, (callback, ms) => { update = callback; delay = ms; }, () => { update = undefined; });
  exports.useEvaluationClock(deadline, true);
  assert.equal(delay, 30_000);
  now += delay;
  update();
  assert.equal(delay, 10_000);
  assert.equal(followUpCountdown(deadline, state).expired, false);
  now = expires;
  update();
  assert.equal(followUpCountdown(deadline, state).expired, true);
  assert.equal(update, undefined);
  now += 60_000;
  resume('active');
  assert.equal(state, now);
  cleanup();
  assert.equal(resume, undefined);
});

test('the open offer disables renewal and clears the discounted price when its clock reaches the cutoff', () => {
  const discountExpiresAt = '2026-07-10T22:00:00Z';
  const expires = Date.parse(discountExpiresAt);
  let now = expires - 1;
  const jsx = (type, props) => ({ type, props });
  const modules = {
    react: { useState: initial => [initial, () => {}] },
    'react/jsx-runtime': { jsx, jsxs: jsx },
    'react-native': { View: 'View', Text: 'Text', Pressable: 'Pressable' },
    'lucide-react-native': {},
    '@/components/ui/Button': { Button: 'Button' },
    '@/components/ui/styles': {},
    '@/hooks/useEvaluationClock': { useEvaluationClock: () => now },
    '@/lib/protocol-evaluation': evaluation,
  };
  const code = ts.transpileModule(readFileSync(new URL('../components/evaluation/FollowUpOffer.tsx', import.meta.url), 'utf8'),
    { compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS } }).outputText;
  const exports = {};
  new Function('require', 'exports', code)(name => modules[name], exports);
  const flatten = node => Array.isArray(node) ? node.flatMap(flatten) : node?.props ? [node, ...flatten(node.props.children)] : [node];
  const render = () => flatten(exports.FollowUpOffer({
    horse: 'Rolo', percent: 20, basePriceCents: 14700, priceCents: 11760, discountUntil: '2026-07-10', discountExpiresAt,
    offer: { achieved: [], work: [], content: { heroEyebrow: '', heroTitle: '', heroBody: '', includesTitle: '', includes: [], priceLabel: '',
      priceNote: '', stepsTitle: '', steps: [], faqTitle: '', faqs: [], button: 'Verleng EquiBoost voor [paard]', unavailable: '' } },
  }));
  const before = render();
  assert.equal(before.find(node => node?.type === 'Button').props.disabled, false);
  assert.ok(before.some(node => node?.props?.accessibilityLabel === '20% korting'));
  now = expires;
  const after = render();
  assert.equal(after.find(node => node?.type === 'Button').props.disabled, true);
  assert.ok(!after.some(node => node?.props?.accessibilityLabel === '20% korting'));
  assert.ok(after.includes('De kortingsperiode is afgelopen.'));
});
