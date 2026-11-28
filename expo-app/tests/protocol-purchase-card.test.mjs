import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';
import { onceDailyOrderItems, scopeOrderItems } from '../lib/protocol-order-scope.ts';
import { protocolStyleGlobals } from './protocol-styles.mjs';

const source = readFileSync(new URL('../app/(tabs)/(pager)/protocol.tsx', import.meta.url), 'utf8');
const screen = source.slice(source.indexOf('export default function ProtocolListScreen()'), source.indexOf('\nfunction ProtocolPreparation('));
const code = ts.transpileModule(screen, { compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS } }).outputText;
const flatten = node => Array.isArray(node) ? node.flatMap(flatten) : node && typeof node === 'object' ? [node, ...flatten(node.props?.children)] : [];
function app(overrides = {}) {
  let horseId = 'rolo', data = { horse: { id: 'rolo', name: 'Rolo' }, showPlusUpsell: true, protocol: null };
  const routes = [];
  let header;
  const jsx = (type, props) => ({ type, props });
  const dependencies = {
    ...Object.fromEntries(['View', 'Text', 'Pressable', 'ScrollView', 'ActivityIndicator', 'PurchasedProtocols', 'Button'].map(name => [name, name])),
    useState: initial => [initial, () => {}], useEffect() {}, useMemo: fn => fn(), useRef: initial => ({ current: initial }),
    useLocalSearchParams: () => ({}), protocolTab: () => null,
    useDb: () => ({ selectHorse() {} }),
    useHorseDashboard: () => ({ horseId, data, revision: 0, refresh() {} }),
    useTabBarPadding: () => 76,
    ...Object.fromEntries(['HorseSwitcher', 'OfflineStrip', 'IconButton', 'ShoppingBag', 'ProtocolTabs'].map(name => [name, name])),
    ...Object.fromEntries(['Today', 'Calendar', 'Nutrition', 'CareAdvice', 'ProtocolAnalysis', 'ProtocolQuestions', 'Sheet', 'WeeklySheet', 'Supplement', 'Label', 'ProtocolOrderList'].map(name => [name, name])),
    HEADER_ICON: '#466362', useHeaderAction: action => { header = action; },
    router: { push: route => routes.push(route) },
    scopeOrderItems: (items, scope) => scope === 'all' ? items : [],
    onceDailyOrderItems: items => items,
    createSerialSave: () => ({ save() {} }), toggleKeys: () => keys => keys, dashboardRequest: async () => ({}),
    shownValue: (overlay, server) => server, latestDashboardRequest: () => 0,
    ...protocolStyleGlobals, ...overrides,
  };
  const exports = {};
  new Function('require', 'exports', ...Object.keys(dependencies), code)(() => ({ jsx, jsxs: jsx }), exports, ...Object.values(dependencies));
  return {
    card: () => flatten(exports.default()).find(node => node?.props?.accessibilityRole === 'link'), routes,
    nodes: () => flatten(exports.default()),
    addHorse: () => flatten(exports.default()).find(node => node?.type === 'Button' && node.props.title === 'Paard toevoegen'),
    headerAction: () => { exports.default(); return flatten(header); },
    set horseId(value) { horseId = value; }, set data(value) { data = value; },
  };
}

test('an eligible selected horse has a protocol purchase card opening the purchase page', () => {
  const screen = app();
  assert.equal(screen.card().props.accessibilityLabel, 'Ontdek het EquiBoost traject voor Rolo');
  screen.card().props.onPress();
  assert.deepEqual(screen.routes, ['/protocol-purchase']);
  screen.horseId = 'nova';
  assert.equal(screen.card(), undefined, 'do not show the previous horse offer while switching');
  screen.data = { horse: { id: 'nova', name: 'Nova' }, showPlusUpsell: true };
  assert.equal(screen.card().props.accessibilityLabel, 'Ontdek het EquiBoost traject voor Nova');
});

test('the selected horse can reopen its submitted evaluation after a follow-up takes over', () => {
  const screen = app({ evaluationDate: value => value });
  screen.data = { horse: { id: 'rolo' }, protocol: { id: 'next', phases: [], orderItems: [] },
    submittedEvaluations: [{ id: 'original', title: 'Eerste plan', endsOn: '2026-12-02' }] };
  screen.card().props.onPress();
  assert.deepEqual(screen.routes, [{ pathname: '/protocol-evaluation', params: { protocolId: 'original' } }]);
  screen.horseId = 'nova';
  assert.equal(screen.card(), undefined);
});

test('opening the order list from a phase keeps its once-daily quantities', () => {
  let cursor = 0;
  const state = [];
  const screen = app({
    onceDailyOrderItems, scopeOrderItems, ProtocolPhaseContent: 'PhaseContent', phaseSubtitle: phase => phase.title,
    useState(initial) {
      const i = cursor++;
      if (!(i in state)) state[i] = initial;
      return [state[i], value => { state[i] = value; }];
    },
  });
  const phase = { id: 'phase', title: 'Fase' };
  const item = { id: 'herb', unit: 'g', components: [{ phaseId: phase.id, selectionId: 'dose', quantity: 140, administrationsPerDay: 2 }] };
  screen.data = { horse: { id: 'rolo' }, protocol: { id: 'plan', orderOnceDaily: true, phases: [phase], orderItems: [item] } };
  const render = () => { cursor = 0; return screen.nodes(); };
  render().find(node => node.type === 'Today').props.onPhase(phase);
  const preview = render();
  assert.equal(preview.find(node => node.type === 'PhaseContent').props.orderItems[0].components[0].quantity, 70);
  preview.find(node => node.type === 'Sheet' && node.props.footer).props.footer.props.onPress();
  assert.equal(render().find(node => node.type === 'ProtocolOrderList').props.items[0].quantityLabel, '70 g');
});

test('switching horses keeps unfinished ticks, replies and errors with their protocol', async () => {
  const tickExports = {};
  const tickCode = ts.transpileModule(readFileSync(new URL('../lib/protocol-order-ticks.ts', import.meta.url), 'utf8'), {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
  }).outputText;
  new Function('exports', tickCode)(tickExports);
  const hooks = [], requests = [];
  let index = 0;
  const screen = app({
    useRef(initial) { return hooks[index++] ??= { current: initial }; },
    useState(initial) {
      const slot = index++;
      if (!(slot in hooks)) hooks[slot] = initial;
      return [hooks[slot], value => { hooks[slot] = typeof value === 'function' ? value(hooks[slot]) : value; }];
    },
    ...tickExports,
    dashboardRequest: (url, body) => new Promise((resolve, reject) => requests.push({ url, body, resolve, reject })),
  });
  const render = horse => {
    screen.horseId = horse;
    screen.data = { horse: { id: horse }, protocol: { id: horse + '-plan', orderItems: [], orderedKeys: [], phases: [] } };
    index = 0;
    const nodes = screen.nodes();
    const list = nodes.find(node => node.type === 'ProtocolOrderList').props;
    return { list, failed: nodes.some(node => node.type === 'Text' && node.props.children?.includes?.('Niet opgeslagen')) };
  };
  const settle = () => new Promise(resolve => setImmediate(resolve));
  render('A').list.onToggle(['x'], true);
  render('B').list.onToggle(['y'], true);
  assert.deepEqual(render('A').list.orderedKeys, ['x']);
  render('A').list.onToggle(['x'], false);
  await settle();
  assert.deepEqual(requests.map(r => r.body.protocol_id), ['A-plan', 'B-plan']);
  requests[1].resolve({ orderedKeys: ['y'] });
  requests[0].resolve({ orderedKeys: ['x'] });
  await settle();
  assert.deepEqual(requests[2].body, { protocol_id: 'A-plan', keys: ['x'], ordered: false });
  requests[2].reject(new Error('offline'));
  await settle();
  assert.deepEqual(render('B').list.orderedKeys, ['y']);
  assert.equal(render('B').failed, false);
  assert.deepEqual(render('A').list.orderedKeys, ['x']);
  assert.equal(render('A').failed, true);
});

test('no purchase card while loading, without a horse, or when an existing protocol/intake blocks purchase', () => {
  const screen = app();
  screen.data = null; assert.equal(screen.card(), undefined);
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, showPlusUpsell: false };
  assert.equal(screen.card(), undefined);
  screen.horseId = ''; screen.data = { horse: { id: '', name: '' }, showPlusUpsell: true };
  assert.equal(screen.card(), undefined);
});

test('a completed plan stays readable with the purchase card for the next protocol below it', () => {
  const screen = app();
  const plan = { id: 'p1', completed: true, orderItems: [], phases: [] };
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, showPlusUpsell: true, protocol: plan };
  assert.equal(screen.card().props.accessibilityLabel, 'Ontdek het EquiBoost traject voor Rolo');
  assert.ok(screen.nodes().some(node => node.type === 'Today'), 'the finished plan is still shown');
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, showPlusUpsell: false, protocol: plan };
  assert.equal(screen.card(), undefined, 'not while a new protocol or intake is already under way');
});

test('a completed plan lists the horse\'s still actionable intakes below it, without itself', () => {
  const screen = app();
  const plan = { id: 'p1', completed: true, orderItems: [], phases: [] };
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, showPlusUpsell: false, protocol: plan };
  const list = screen.nodes().find(node => node.type === 'PurchasedProtocols');
  assert.deepEqual(list.props, { excludeProtocolIds: ['p1'], actionableOnly: true });
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, showPlusUpsell: false, protocol: { ...plan, completed: false } };
  assert.ok(!screen.nodes().some(node => node.type === 'PurchasedProtocols'), 'a running plan keeps its own Vandaag');
});

test('without a horse the protocol tab explains why it is empty and offers to add one', () => {
  const screen = app();
  assert.equal(screen.addHorse(), undefined);
  screen.horseId = ''; screen.data = { horse: { id: '', name: '' }, showPlusUpsell: false };
  screen.addHorse().props.onPress();
  assert.deepEqual(screen.routes, ['/onboarding/add-horse']);
});

test('the selected horse and the order list sit in the header bar', () => {
  const screen = app();
  assert.ok(screen.headerAction().some(node => node.type === 'HorseSwitcher'));
  assert.ok(!screen.headerAction().some(node => node.type === 'IconButton'), 'no order list without a protocol');
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, showPlusUpsell: false, protocol: { id: 'p1', orderItems: [], phases: [] } };
  const orders = screen.headerAction().find(node => node.type === 'IconButton');
  assert.equal(orders.props.accessibilityLabel, 'Open bestellijst');
  assert.ok(screen.headerAction().some(node => node.type === 'HorseSwitcher'));
});

test('an order save survives switching away and cannot replay over a later cached dashboard', async () => {
  const orderLogic = {};
  const source = readFileSync(new URL('../lib/protocol-order-ticks.ts', import.meta.url), 'utf8');
  new Function('exports', ts.transpileModule(source, {compilerOptions: {module: ts.ModuleKind.CommonJS}}).outputText)(orderLogic);
  const slots = [], effects = [], writes = [];
  let cursor = 0, horse = 'a', revision = 1, serverKeys = [];
  const memo = (fn, deps) => {
    const i = cursor++;
    if (!slots[i] || deps.some((v, n) => !Object.is(v, slots[i].deps[n]))) slots[i] = { deps, value: fn() };
    return slots[i].value;
  };
  const screen = app({
    ...orderLogic,
    useState(initial) {
      const i = cursor++;
      if (!(i in slots)) slots[i] = initial;
      return [slots[i], value => { slots[i] = typeof value === 'function' ? value(slots[i]) : value; }];
    },
    useMemo: memo, useRef: initial => memo(() => ({current: initial}), []),
    useEffect: (fn, deps) => memo(() => effects.push(fn), deps),
    useHorseDashboard: () => ({horseId: horse, revision, refresh() {}, data: {
      horse: {id: horse}, protocol: {id: horse + '-plan', phases: [], orderItems: [], orderedKeys: serverKeys},
    }}),
    latestDashboardRequest: () => revision,
    dashboardRequest: () => new Promise((resolve, reject) => writes.push({resolve, reject})),
  });
  const render = () => {
    cursor = 0;
    const list = screen.nodes().find(node => node.type === 'ProtocolOrderList').props;
    effects.splice(0).forEach(effect => effect());
    return list;
  };
  const flush = () => new Promise(setImmediate);
  render().onToggle(['a1'], true);
  await flush();
  horse = 'b';
  render().onToggle(['b1'], true);
  await flush();
  writes[0].reject(new Error('offline'));
  await flush();
  assert.deepEqual(render().orderedKeys, ['b1']);
  horse = 'a';
  assert.deepEqual(render().orderedKeys, [], 'the failed write settled while another horse was displayed');
  horse = 'b';
  writes[1].resolve({orderedKeys: ['b1']});
  await flush();
  assert.deepEqual(render().orderedKeys, ['b1']);
  revision = 2;
  assert.deepEqual(render().orderedKeys, [], 'a second device removed the tick before this refresh');
  revision = 0;
  assert.deepEqual(render().orderedKeys, [], 'reloading cached data cannot resurrect the acknowledged overlay');

  revision = 3;
  render().onTwiceDailyChange(false);
  await flush();
  horse = 'a';
  assert.equal(render().twiceDaily, true);
  writes[2].resolve({orderOnceDaily: true});
  await flush();
  horse = 'b';
  assert.equal(render().twiceDaily, false, 'the earlier dashboard cannot undo a saved setting');
  revision = 4;
  assert.equal(render().twiceDaily, true, 'a later dashboard supplies the current setting');
});

test('every protocol tab ends with where to go with questions: the FAQ or Shelby', () => {
  const screen = app();
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, protocol: { id: 'p1', orderItems: [], phases: [] } };
  const questions = screen.nodes().filter(node => node.type === 'ProtocolQuestions');
  assert.equal(questions.length, 1);
  questions[0].props.onFaq();
  questions[0].props.onShelby();
  assert.deepEqual(screen.routes, ['/equiboost-faq', { pathname: '/nova-chat', params: { horseId: 'rolo', protocolId: 'p1' } }]);
  screen.data = { horse: { id: 'rolo', name: 'Rolo' }, protocol: null };
  assert.ok(!screen.nodes().some(node => node.type === 'ProtocolQuestions'), 'not without an EquiBoost protocol');
});
