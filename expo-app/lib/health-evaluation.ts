/**
 * The structured health evaluation (version 2). The server sends the whole form; these helpers mirror its rules
 * (App\Support\HealthEvaluationForm) so the app can show and check the same questions before saving.
 */
export type Condition = { id: string; in?: string[]; notIn?: string[]; answered?: boolean };

export type HealthQuestion = {
  id: string;
  type: 'choice' | 'multi' | 'text' | 'scale' | 'matrix' | 'note' | 'photos';
  label: string;
  hint?: string;
  placeholder?: string;
  options?: string[];
  rows?: { id: string; label: string }[];
  optional?: boolean;
  follow?: boolean;
  details?: boolean;
  none?: string;
  tone?: 'alert';
  showIf?: Condition;
  /** photos: one upload per slot, with instructions and an optional caption. */
  slots?: { id: string; label: string }[];
  instructions?: string;
  caption?: { label: string; placeholder: string };
};

export type HealthStep = {
  id: string;
  kind?: 'intro' | 'done';
  title: string;
  eyebrow?: string;
  heading?: string;
  lead?: string;
  complaint?: string;
  showIf?: Condition;
  questions?: HealthQuestion[];
};

export type HealthComplaint = { key: string; label: string; short: string; text: string; startSeverity: number | null };

export type HealthForm = { version: 2; horseName: string; complaints: HealthComplaint[]; steps: HealthStep[] };

export type HealthAnswer = string | number | string[] | Record<string, string>;
export type HealthAnswers = Record<string, HealthAnswer>;

export type HealthAdvice = { outcome: 'stable' | 'follow_up'; reasons: string[]; improvements: string | null };

export type HealthPhoto = { id: string; slot: string; url: string };

export function visible(condition: Condition | undefined, answers: HealthAnswers): boolean {
  if (!condition) return true;
  const value = answers[condition.id];
  const values = Array.isArray(value) ? value : value === undefined || value === '' ? [] : [String(value)];
  if (condition.answered && !values.length) return false;
  if (condition.in) return values.some(v => condition.in!.includes(v));
  if (condition.notIn) return !values.some(v => condition.notIn!.includes(v)) || values.some(v => !condition.notIn!.includes(v));
  return true;
}

export const visibleSteps = (form: HealthForm, answers: HealthAnswers) => form.steps.filter(step => visible(step.showIf, answers));

export const visibleQuestions = (step: HealthStep, answers: HealthAnswers) => (step.questions ?? []).filter(q => visible(q.showIf, answers));

export function answered(question: HealthQuestion, value: HealthAnswer | undefined): boolean {
  if (value === undefined || value === null) return false;
  switch (question.type) {
    case 'text': return typeof value === 'string' && value.trim() !== '';
    case 'choice': return typeof value === 'string' && value !== '';
    case 'scale': return typeof value === 'number';
    case 'multi': return Array.isArray(value) && value.length > 0;
    case 'matrix': return typeof value === 'object' && !Array.isArray(value) && (question.rows ?? []).every(row => !!(value as Record<string, string>)[row.id]);
    default: return true;
  }
}

/** The ids of visible questions in this step that still need an answer (including the text per chosen option). */
export function missing(step: HealthStep, answers: HealthAnswers, photoSlots: string[] = []): string[] {
  const out: string[] = [];
  for (const question of visibleQuestions(step, answers)) {
    if (question.type === 'note' || question.optional) continue;
    if (question.type === 'photos') {
      if ((question.slots ?? []).some(slot => !photoSlots.includes(slot.id))) out.push(question.id);
      continue;
    }
    if (!answered(question, answers[question.id])) { out.push(question.id); continue; }
    if (question.type === 'multi' && question.details) {
      const details = (answers[`${question.id}_details`] ?? {}) as Record<string, string>;
      if ((answers[question.id] as string[]).some(option => option !== question.none && !details[option]?.trim())) out.push(`${question.id}_details`);
    }
  }
  return out;
}

/** Choosing the "none" option clears the others, and choosing another option clears "none". */
export function toggleMulti(question: HealthQuestion, current: string[] | undefined, option: string): string[] {
  const list = current ?? [];
  if (option === question.none) return list.includes(option) ? [] : [option];
  const rest = list.filter(o => o !== question.none);
  return rest.includes(option) ? rest.filter(o => o !== option) : [...rest, option];
}

/** Keeps only the answers to questions that are visible, as the server does when saving. */
export function shownAnswers(form: HealthForm, answers: HealthAnswers): HealthAnswers {
  const out: HealthAnswers = {};
  for (const step of form.steps) {
    for (const question of step.questions ?? []) {
      if (question.type === 'note' || !visible(step.showIf, out) || !visible(question.showIf, out)) continue;
      if (answers[question.id] !== undefined) out[question.id] = answers[question.id];
      if (answers[`${question.id}_details`] !== undefined) out[`${question.id}_details`] = answers[`${question.id}_details`];
      if (answers[`${question.id}_caption`] !== undefined) out[`${question.id}_caption`] = answers[`${question.id}_caption`];
    }
  }
  return out;
}
