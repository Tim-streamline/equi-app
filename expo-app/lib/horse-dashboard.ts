export type LibraryRecommendation = {
  id: string;
  title: string;
  format: string;
  description?: string;
  durationLabel?: string;
  heroImageUrl?: string | null;
  creditCost: number;
  isPlus?: boolean;
  equiboostAccess?: 'only' | 'included' | null;
  unlocked: boolean;
  phaseContext?: string;
};
export type DoseBuildupDisplay = {
  date: string;
  currentStep: number | null;
  totalSteps: number;
  currentDosage: string | null;
  previousDosage: string | null;
  fullDosage: string | null;
  next: { day: number; dosage: string | null; afterRecordedDays: number } | null;
  schedule: { day: number; dosage: string | null }[];
};
export type DashboardSupplement = {
  recordedOnly?: boolean;
  buildup?: DoseBuildupDisplay | null;
  buildupLabel?: string | null;
  administration?: number;
  administrationsPerDay?: number;
  phaseId?: string;
  phaseOrder?: number;
  id: string;
  name: string;
  dosage: string | null;
  description?: string;
  instructions?: string;
  frequencyLabel?: string;
  phaseTitle: string;
  done?: boolean;
};
export type DashboardOrderItem = {
  id: string;
  productKey: string;
  name: string;
  catalogIds: string[];
  selectionIds: string[];
  quantity: number | null;
  unit: string | null;
  quantityLabel: string | null;
  calculationComplete: boolean;
  calculationBasis: 'daily_7_per_week';
  purchaseOptions: { id?: string; catalogId?: string | null; url: string; label: string }[];
  components: {
    selectionId: string; phaseId: string; dosePerAdministration: number | null;
    administrationsPerDay: number; daysPerWeek: number;
    unit: string | null; administrationsPerWeek: number | null; scheduledWeeks: number;
    administrations: number | null; quantity: number | null;
  }[];
};
export type DashboardPhase = {
  id: string;
  title: string;
  description?: string;
  weekLabel: string;
  durationWeeks: number;
  durationLabel: string;
  currentPhaseWeek: number | null;
  state: "active" | "done" | "preview" | "locked";
  accessible: boolean;
  startsAt: string | null;
  endsAt: string | null;
  weekStart: number;
  weekEnd: number;
  contentAvailable: boolean;
  availableAt: string | null;
  statusLabel: string;
  supplements: DashboardSupplement[];
};
export type DashboardNotification = {
  id: string;
  type: "weekly_update" | "next_phase";
  title: string;
  body: string;
  items: DashboardSupplement[];
  orderItems?: DashboardSupplement[];
  phaseId?: string;
};
export type DashboardAdvice = {
  id: string;
  title: string;
  description?: string;
  action: "do" | "avoid";
  note?: string;
  frequency?: string;
  url?: string;
  ctaLabel?: string;
  /** Written by the therapist for this protocol only, outside the measure library. */
  manual?: boolean;
  /** Protocol phases this advice is limited to; absent or empty means the whole protocol. */
  phaseIds?: string[];
  phaseLabel?: string | null;
};
// `action` is optional: backends from before movement advice became editable omit it.
export type CareAdvice = Omit<DashboardAdvice, "action"> & {
  action?: DashboardAdvice["action"];
};
export type DashboardProtocol = {
  paused?: boolean;
  completed?: boolean;
  /** Completed, or past its last day. */
  finished?: boolean;
  preparing?: boolean;
  startedAt?: string | null;
  id: string;
  title: string;
  currentDay: number;
  currentWeek: number;
  totalWeeks: number;
  progressPercent: number;
  progressKnown?: boolean;
  statusLabel: string;
  todayLabel: string;
  dateLabel?: string;
  weekLabel?: string;
  /** Set while the last week of a phase is extended until the products still short are caught up. */
  extension?: DashboardExtension | null;
  phaseLabel: string;
  phases: DashboardPhase[];
  orderItems: DashboardOrderItem[];
  orderDiscount?: string;
  /** Order-list products the customer ticked off, as "productKey:phaseId". */
  orderedKeys?: string[];
  /** The customer gives only one gift a day; the order list then counts one gift for every product. */
  orderOnceDaily?: boolean;
  notifications: DashboardNotification[];
  today: {
    items: DashboardSupplement[];
    total: number;
    done: number;
    percentage: number;
  };
  calendar: {
    month: string;
    label: string;
    previousMonth: string;
    nextMonth: string;
    cells: ({
      date: string;
      day: number;
      state: "default" | "complete" | "partial" | "missed";
      isToday: boolean;
      available?: boolean;
      total?: number;
      done?: number;
      recordedOnly?: boolean;
    } | null)[];
  };
  nutrition: {
    advice?: { id: string; title: string; description?: string; manual?: boolean; phaseIds?: string[]; phaseLabel?: string | null }[];
    roughage: {
      rangeLabel: string | null;
      description: string;
      sugar: string;
      protein: string;
    };
    hayLibraryItem: LibraryRecommendation | null;
    waterLibraryItem: LibraryRecommendation | null;
    feeds: {
      id: string;
      name: string;
      dosage?: string;
      status: "continue" | "stop";
      note?: string;
    }[];
    water: { types: string[]; needsAnalysis: boolean; advice?: string };
  };
  management: { id: string; title: string; items: DashboardAdvice[] }[];
  movement: CareAdvice[];
  analysis: {
    summary: string;
    priorities: { id: string; title: string; body: string }[];
    observations: string[];
    expectationFollowUp?: string | null;
  } | null;
};
/** A protocol card on Home: the server's summary of one horse's protocol in progress. */
export type HorseProtocolSummary = {
  evaluation?: {
    available: boolean; endsOn: string | null; daysRemaining: number | null; discountUntil: string | null; discountEligible: boolean;
    submissionUntil?: string | null; discountExpiresAt?: string | null; acceptingAnswers?: boolean;
    /** The owner has sent the evaluation. */
    submitted?: boolean;
    /** The therapist closed the plan, possibly before its scheduled end. */
    completed?: boolean;
  };
  preparing?: boolean;
  /** Paused by the therapist. Absent in responses from before this field. */
  paused?: boolean;
  /** Completed, or past its last day. Absent in responses from before this field. */
  finished?: boolean;
  startedAt?: string | null;
  horseId: string;
  horseName: string;
  id: string;
  statusLabel: string;
  currentDay: number;
  currentWeek: number;
  progressPercent: number;
  progressKnown?: boolean;
  phaseLabel?: string;
};

export type HorseDashboard = {
  generatedAt: string;
  timezone?: string;
  date: string;
  greeting: string;
  horse: { id: string; name: string };
  hasPlus: boolean;
  showPlusUpsell: boolean;
  homeUpsell?: { title: string; body: string; button: string };
  variant: "basic" | "plus" | "without-horse";
  credits: number;
  plusOffer: {
    name: string;
    description: string | null;
    priceLabel: string;
    priceSuffix: string | null;
    benefits: string[];
  } | null;
  seasonalTip: {
    id: string;
    intro?: string;
    month: string;
    title?: string;
    body: string;
    item: LibraryRecommendation | null;
  } | null;
  recommendations: LibraryRecommendation[];
  protocol: DashboardProtocol | null;
  /** Per horse with a protocol in progress, sorted by name (absent in older cached responses). */
  horseProtocols?: HorseProtocolSummary[];
  submittedEvaluations?: { id: string; title: string; endsOn: string }[];
  evaluationDrafts?: Pick<HorseProtocolSummary, 'id' | 'horseId' | 'horseName' | 'evaluation'>[];
};

// A response/cache from a previous selection must never appear under the new horse.
export function dashboardForHorse(
  data: HorseDashboard | null,
  horseId: string,
): HorseDashboard | null {
  return data?.horse.id === horseId ? data : null;
}

export function libraryPath(
  item: Pick<LibraryRecommendation, "id" | "format">,
) {
  return {
    pathname:
      item.format === "video"
        ? "/(tabs)/library/video/[id]"
        : "/(tabs)/library/article/[id]",
    params: { id: item.id },
  };
}

/** Recalculate cached phase labels and evaluation availability on midnight/resume. */
export function dashboardAtTime(data: HorseDashboard, now: Date): HorseDashboard {
  const expired = (evaluation: HorseProtocolSummary['evaluation']) =>
    Date.parse(evaluation?.discountExpiresAt ?? '') <= now.getTime();
  if (data.horseProtocols) {
    data = { ...data, horseProtocols: data.horseProtocols.map(card => {
      const evaluation = card.evaluation;
      if (!evaluation || !expired(evaluation)) return card;
      return { ...card, evaluation: { ...evaluation, available: evaluation.available && !!evaluation.submitted,
        acceptingAnswers: false, discountEligible: false } };
    }) };
  }
  if (data.evaluationDrafts) {
    data = { ...data, evaluationDrafts: data.evaluationDrafts.filter(card => !expired(card.evaluation)) };
  }
  if (!data.protocol) return data;
  if (data.protocol.preparing) return data;
  const completed = data.protocol.completed;
  const phases = data.protocol.phases.map((phase): DashboardPhase => {
    const available = Date.parse(phase.availableAt ?? '');
    const start = Date.parse(phase.startsAt ?? '');
    const end = Date.parse(phase.endsAt ?? '');
    const time = now.getTime();
    const state = !Number.isFinite(available) || time < available ? 'locked'
      : time < start ? 'preview' : time < end && !completed ? 'active' : 'done';
    const durationWeeks = Math.max(0, phase.weekEnd - phase.weekStart + 1);
    // Count calendar dates in the response timezone, not 24-hour periods across DST.
    const dateParts = new Intl.DateTimeFormat('en-CA', {
      timeZone: data.timezone ?? 'Europe/Amsterdam', year: 'numeric', month: '2-digit', day: '2-digit',
    });
    const dayNumber = (date: Date) => {
      const parts = Object.fromEntries(dateParts.formatToParts(date).map((part) => [part.type, part.value]));
      return Date.UTC(Number(parts.year), Number(parts.month) - 1, Number(parts.day)) / 86400000;
    };
    const currentPhaseWeek = state === 'active'
      ? Math.min(durationWeeks, Math.max(1, Math.floor((dayNumber(now) - dayNumber(new Date(start))) / 7) + 1)) : null;
    return { ...phase, state, durationWeeks, currentPhaseWeek,
      durationLabel: phase.weekStart > 0 ? `Duur: ${durationWeeks} ${durationWeeks === 1 ? 'week' : 'weken'}` : 'Nog niet ingepland', accessible: state !== 'locked',
      statusLabel: completed ? 'Herstelplan afgerond' : state === 'active' ? `Actief · week ${currentPhaseWeek} van ${durationWeeks}`
        : state === 'preview' ? 'Start volgende week' : state === 'done' ? 'Afgerond'
          : phase.weekStart ? `Start in protocolweek ${phase.weekStart}` : 'Nog niet ingepland',
      description: phase.description,
      supplements: state === 'locked' ? [] : phase.supplements,
    };
  });
  const allowed = new Set(phases.flatMap((phase) => phase.supplements.map((item) => item.id)));
  return { ...data, protocol: { ...data.protocol, phases,
    // Aggregate order rows intentionally cover the full protocol, including future phases.
    // Old cached supplement rows retain their prior visibility restriction.
    orderItems: data.protocol.orderItems.filter((item) => item.productKey || allowed.has(item.id)),
    notifications: data.protocol.notifications.filter((notice) => notice.type !== 'next_phase'
      || phases.some((phase) => phase.id === notice.phaseId && phase.state === 'preview')),
  } };
}

/** An extended last week of a phase: only the products still short of their days stay on the schedule. */
export type DashboardExtension = {
  /** Every running phase is catching up: the week shown waits for these products. */
  extended?: boolean;
  /** While extended, the week that starts once they are caught up; null when the plan ends then. */
  nextWeek: number | null;
  /** remaining: days each still has to be given, today's tick not counted. */
  items: { id: string; name: string; remaining: number }[];
};
