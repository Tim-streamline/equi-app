import assert from 'node:assert/strict';
import test from 'node:test';
import { RefreshSafety } from '../lib/refresh-safety-core.ts';
import { reconcileEvaluation, evaluationComplete, evaluationMoney, horsePossessive } from '../lib/protocol-evaluation.ts';

test('evaluation requires every current question and rejects whitespace-only answers', () => {
  assert.equal(evaluationComplete({ changes: 'Changes', experience: 'Experience' }, { changes: 'Goed' }), false);
  assert.equal(evaluationComplete({ changes: 'Changes' }, { changes: '  ' }), false);
  assert.equal(evaluationComplete({ changes: 'Changes' }, { changes: 'Verbeterd' }), true);
  assert.equal(evaluationComplete({}, {}), false);
});

test('Dutch possessives and discounted price remain readable', () => {
  assert.equal(horsePossessive('Moos'), "Moos'");
  assert.equal(horsePossessive('Alano'), "Alano's");
  assert.match(evaluationMoney(13230), /132,30/);
});

test('a stale draft keeps local edits, includes remote edits and identifies conflicting answers', () => {
  assert.deepEqual(reconcileEvaluation({ a: 'old', b: 'old' }, { a: 'mine', b: 'old', c: 'new' }, { a: 'theirs', b: 'changed' }), {
    answers: { a: 'mine', b: 'changed', c: 'new' }, conflicts: { a: 'theirs' },
  });
});

test('an evaluation stays open through a pending save and conflict refetch', async () => {
  const { readFileSync } = await import('node:fs');
  const { default: ts } = await import('typescript');
  const helpers = await import('../lib/protocol-evaluation.ts');
  const jsx = (type, props) => ({ type, props });
  const state = [], effects = [], stored = { horseName: 'Nova', revision: 0, questions: { a: 'Hoe gaat het?', b: 'Wat viel op?' }, answers: {}, questionVersion: 'v', discountUntil: '2026-12-09' };
  let cursor = 0, guard, destination, back = 0, fetches = 0, saves = 0, rejectSave, finishRefresh, finishSave;
  let routeParams = { protocolId: 'p' };
  const safety = new RefreshSafety();
  const modules = {
    react: {
      useState(value) { const i = cursor++; if (!(i in state)) state[i] = value;
        return [state[i], next => { state[i] = typeof next === 'function' ? next(state[i]) : next; }]; },
      useRef(value) { const i = cursor++; return state[i] ??= { current: value }; },
      useEffect(fn, deps) {
        const i = cursor++;
        if (!state[i] || deps.some((value, j) => value !== state[i].deps[j])) {
          effects.push(() => { state[i]?.cleanup?.(); state[i] = { deps, cleanup: fn() }; });
        }
      },
    },
    'react/jsx-runtime': { jsx, jsxs: jsx }, 'react-native': { View: 'View', Text: 'Text' },
    '@react-navigation/native': { usePreventRemove: value => { guard = value; } },
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView' },
    'expo-router': { useLocalSearchParams: () => routeParams, router: { canGoBack: () => true, back: () => back++, replace: path => { destination = path; } } },
    '@/components/ui/KeyboardForm': { KeyboardTextInput: 'Input', KeyboardScrollView: 'Scroll', KeyboardViewport: 'Viewport' },
    '@/components/ui/SubHeader': { SubHeader: 'Header' }, '@/components/ui/Button': { Button: 'Button' },
    '@/lib/refresh-safety': { registerRefreshProtection: safety.register }, '@/components/evaluation/HealthEvaluation': { HealthEvaluation: 'HealthEvaluation' },
    '@/components/evaluation/EvaluationSubmitConfirmation': { EvaluationSubmitConfirmation: 'Confirmation' },
    '@/db/hooks': { useCurrentUserId: () => 'owner' },
    '@/lib/account-session': { accountSession: { revision: 0 } }, '@/lib/protocol-evaluation': helpers, '@/components/ui/styles': {},
    '@/hooks/useEvaluationClock': { useEvaluationClock: () => Date.now() },
    '@/hooks/useHorseDashboard': { dashboardRequest: (_url, body) => {
      if (body && ++saves === 1) return Promise.resolve({ ...stored, revision: 1, answers: { b: body.answers.b.trim() } });
      if (body) return new Promise((resolve, reject) => { finishSave = resolve; rejectSave = reject; });
      if (++fetches === 1) return Promise.resolve(stored);
      return new Promise(resolve => { finishRefresh = resolve; });
    } },
  };
  const code = ts.transpileModule(readFileSync(new URL('../app/protocol-evaluation.tsx', import.meta.url), 'utf8'),
    { compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText;
  const exports = {};
  new Function('require', 'exports', code)(key => { assert.ok(key in modules, key); return modules[key]; }, exports);
  const form = exports.default();
  const flatten = n => Array.isArray(n) ? n.flatMap(flatten) : n?.props ? [n, ...flatten(n.props.children)] : [];
  const render = () => {
    cursor = 0;
    const nodes = flatten(form.type(form.props));
    for (const effect of effects.splice(0)) effect();
    return nodes;
  };
  render(); await Promise.resolve();
  render().find(x => x.props.accessibilityLabel === stored.questions.b).props.onChangeText('Goed ');
  const dirty = render();
  await assert.rejects(safety.prepare(), /wijzigingen/);
  dirty.find(x => x.props.title === 'Concept opslaan').props.onPress();
  render();
  await assert.rejects(safety.prepare(), /Wacht/);
  await Promise.resolve();
  const clean = render();
  await safety.prepare();
  clean.find(x => x.type === 'Input').props.onChangeText('Mijn antwoord');
  const nodes = render();
  nodes.find(x => x.props.title === 'Concept opslaan').props.onPress();
  nodes.find(x => x.type === 'Header').props.onBack();
  render(); assert.equal(guard, true); assert.equal(back, 0);
  rejectSave(new Error('(412)')); await Promise.resolve();
  render(); assert.equal(guard, true);
  finishRefresh({ ...stored, revision: 2, answers: { a: 'Eerder opgeslagen', b: 'Nieuwe observatie' } }); await Promise.resolve();
  const after = render();
  assert.equal(after.find(x => x.type === 'Input').props.value, 'Mijn antwoord');
  assert.equal(after.find(x => x.props.accessibilityLabel === stored.questions.b).props.value, 'Nieuwe observatie');
  assert.equal(guard, false);
  await assert.rejects(safety.prepare(), /wijzigingen/);
  const prompt = () => render().find(x => x.type === 'Confirmation');
  const submit = () => render().find(x => x.props.title === 'Verstuur mijn gezondheidsevaluatie').props.onPress();
  submit();
  assert.equal(prompt().props.open, true);
  assert.equal(saves, 2);
  prompt().props.onClose();
  assert.equal(prompt().props.open, false);
  assert.equal(saves, 2);
  submit();
  prompt().props.onConfirm();
  rejectSave(new Error('(409)')); await Promise.resolve();
  assert.equal(render().find(x => x.type === 'Input').props.value, 'Mijn antwoord');
  await assert.rejects(safety.prepare(), /wijzigingen/);
  after.find(x => x.type === 'Header').props.onBack();
  assert.equal(back, 1);
  submit();
  prompt().props.onConfirm();
  finishSave({ ...stored, submittedAt: '2026-08-22T16:00:00Z', locked: true, revision: 3, answers: { a: 'Mijn antwoord', b: 'Nieuwe observatie' } });
  await Promise.resolve();
  render().find(x => x.props.title === 'Terug naar Home').props.onPress();
  assert.equal(destination, '/(tabs)/(pager)/home');
  render().find(x => x.type === 'Header').props.onBack();
  assert.equal(render().find(x => x.type === 'Input').props.editable, false);
  assert.equal(render().some(x => x.props.title === 'Verstuur mijn gezondheidsevaluatie'), false);
  for (const hook of state) hook?.cleanup?.();
  await safety.prepare();
  assert.equal(saves, 4);

  routeParams = { protocolId: 'p', userId: 'other', horseId: 'h' };
  assert.ok(flatten(exports.default()).some(x => x.props.children === 'Deze herinnering hoort bij een ander account.'));
  assert.equal(fetches, 2);
});
