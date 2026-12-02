import { shortDate } from './protocol-calendar.ts';
import type { HealthAdvice, HealthForm, HealthPhoto } from './health-evaluation.ts';

export type ProtocolEvaluationData = {
  available: boolean; protocolId: string; horseId: string; horseName: string;
  endsOn: string; daysRemaining: number; discountUntil: string; discountEligible: boolean; completed?: boolean;
  submissionUntil?: string; discountExpiresAt?: string; acceptingAnswers?: boolean;
  questions: Record<string, string>; questionVersion: string; revision: number; answers: Record<string, string>; submittedAt: string | null;
  basePriceCents: number; priceCents: number; discountPercent: number; durationMonths: number;
  /** 2 = the structured health evaluation (form); 1 = the earlier open questions. */
  schemaVersion?: 1 | 2; form?: HealthForm | null; advice?: HealthAdvice | null; locked?: boolean;
  photos?: HealthPhoto[];
  /** The follow-up offer: only after a follow-up advice, within the discount week. */
  offer?: { content: import('../components/evaluation/FollowUpOffer').OfferContent; achieved: string[]; work: string[] } | null;
};

export const evaluationMoney = (cents: number) => new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' }).format(cents / 100);
export const evaluationDate = (date: string) => shortDate(date, { day: 'numeric', month: 'long', year: 'numeric' });
export const horsePossessive = (name: string) => `${name}'${/s$/i.test(name) ? '' : 's'}`;

export const EVALUATION_CLOSED_MESSAGE = 'De inzendtermijn voor deze evaluatie is verstreken.';
export const EVALUATION_SUBMITTED_MESSAGE = 'Je evaluatie is verstuurd en kan niet meer worden aangepast.';

export function evaluationHasExpired(expiresAt: string | null | undefined, now = Date.now()) {
  return Date.parse(expiresAt ?? '') <= now;
}

/** The API supplies an absolute instant for Amsterdam midnight. */
export function followUpCountdown(expiresAt: string | undefined, now = Date.now()) {
  const left = Date.parse(expiresAt ?? '') - now;
  const expired = !(left > 0);
  const minutes = expired ? 0 : Math.ceil(left / 60000);

  return { expired, days: Math.floor(minutes / 1440), hours: Math.floor((minutes % 1440) / 60), minutes: minutes % 60 };
}

export function evaluationComplete(questions: Record<string, string>, answers: Record<string, string>) {
  return Object.keys(questions).length > 0 && Object.keys(questions).every(key => !!answers[key]?.trim());
}

/** Keep local edits and bring in answers edited elsewhere since the form was opened. */
export function reconcileEvaluation(base: Record<string, string>, local: Record<string, string>, saved: Record<string, string>) {
  const answers = { ...saved };
  const conflicts: Record<string, string> = {};
  for (const key of Object.keys(local)) {
    if ((local[key] ?? '') === (base[key] ?? '')) continue;
    if ((saved[key] ?? '') !== (base[key] ?? '') && (saved[key] ?? '') !== local[key]) conflicts[key] = saved[key] ?? '';
    answers[key] = local[key];
  }
  return { answers, conflicts };
}
