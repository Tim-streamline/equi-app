import { useEffect, useRef, useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { usePreventRemove } from '@react-navigation/native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import { KeyboardScrollView, KeyboardTextInput, KeyboardViewport } from '@/components/ui/KeyboardForm';
import { SubHeader } from '@/components/ui/SubHeader';
import { Button } from '@/components/ui/Button';
import { dashboardRequest } from '@/hooks/useHorseDashboard';
import { accountSession } from '@/lib/account-session';
import { registerRefreshProtection } from '@/lib/refresh-safety';
import { EVALUATION_CLOSED_MESSAGE, EVALUATION_SUBMITTED_MESSAGE, evaluationDate, evaluationHasExpired, type ProtocolEvaluationData } from '@/lib/protocol-evaluation';
import { useEvaluationClock } from '@/hooks/useEvaluationClock';
import { missing, shownAnswers, toggleMulti, visibleQuestions, visibleSteps, type HealthAnswers, type HealthForm, type HealthPhoto, type HealthQuestion, type HealthStep } from '@/lib/health-evaluation';
import { EvaluationPhotos } from '@/components/evaluation/EvaluationPhotos';
import { EvaluationSubmitConfirmation } from '@/components/evaluation/EvaluationSubmitConfirmation';
import { FollowUpOffer } from '@/components/evaluation/FollowUpOffer';
import { HOME_NOTICE_BODY, HOME_NOTICE_LINK, PLAIN_CARD } from '@/components/ui/styles';

type Data = ProtocolEvaluationData & { form: HealthForm };
type Screen = 'form' | 'result' | 'offer';

const CHIP = 'min-h-[40px] justify-center rounded-full border px-4 py-2';
const chipClass = (on: boolean) => `${CHIP} ${on ? 'border-teal-800 bg-teal-800' : 'border-ink-15 bg-white'}`;
const chipText = (on: boolean) => `font-sans text-[14px] ${on ? 'text-white' : 'text-ink'}`;
const INPUT = 'mt-3 min-h-[96px] rounded-[14px] border border-ink-15 bg-canvas p-3 font-sans text-[15px] leading-[22px] text-ink';

export function HealthEvaluation({ initial, protocolId }: { initial: Data; protocolId: string }) {
  const [data, setData] = useState<Data>(initial);
  const [answers, setAnswers] = useState<HealthAnswers>((initial.answers ?? {}) as HealthAnswers);
  const [saved, setSaved] = useState<HealthAnswers>((initial.answers ?? {}) as HealthAnswers);
  const [index, setIndex] = useState(0);
  const [view, setView] = useState<Screen>(initial.submittedAt ? 'result' : 'form');
  const [showErrors, setShowErrors] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(''), [notice, setNotice] = useState('');
  const [photos, setPhotos] = useState<HealthPhoto[]>(initial.photos ?? []);
  const photoSlots = photos.map(p => p.slot);
  const pending = useRef(false);
  const scroll = useRef<KeyboardScrollView>(null);
  const now = useEvaluationClock(data.discountExpiresAt);
  const expired = evaluationHasExpired(data.discountExpiresAt, now) || data.acceptingAnswers === false;
  const canEdit = !expired && !data.submittedAt && !data.locked;
  usePreventRemove(busy, () => {});
  const dirty = JSON.stringify(shownAnswers(data.form, answers)) !== JSON.stringify(shownAnswers(data.form, saved));
  const refreshReason = busy ? 'Wacht tot je evaluatie is opgeslagen.' : dirty && canEdit ? 'Bewaar je antwoorden of ga terug om ze te verwerpen.' : null;
  useEffect(() => { if (refreshReason) return registerRefreshProtection({ reason: () => refreshReason }); }, [refreshReason]);

  const steps = visibleSteps(data.form, answers);
  const step = steps[Math.min(index, steps.length - 1)];
  const formSteps = steps.filter(s => !s.kind);
  const position = formSteps.indexOf(step);
  const errors = showErrors && canEdit ? missing(step, answers, photoSlots) : [];
  const set = (id: string, value: HealthAnswers[string] | undefined) => {
    if (pending.current || !canEdit) return;
    setAnswers(previous => {
      const next = { ...previous };
      if (value === undefined) delete next[id]; else next[id] = value;
      return next;
    });
  };
  const top = () => scroll.current?.scrollTo({ y: 0, animated: false });

  async function save(submit: boolean) {
    if (pending.current || !canEdit) return;
    const revision = accountSession.revision;
    pending.current = true; setBusy(true); setError(''); setNotice('');
    try {
      const result: Data = await dashboardRequest(`/api/protocols/${protocolId}/evaluation`, {
        answers: shownAnswers(data.form, answers), submit, revision: data.revision, question_version: data.questionVersion,
      });
      if (revision !== accountSession.revision) return;
      setData(result); setAnswers((result.answers ?? {}) as HealthAnswers); setSaved((result.answers ?? {}) as HealthAnswers); setPhotos(result.photos ?? []);
      if (submit) { setView('result'); top(); } else setNotice('Je concept is opgeslagen. Je kunt later verdergaan.');
    } catch (failure) {
      const message = String(failure);
      if (message.includes('(410)')) setData(previous => ({ ...previous, acceptingAnswers: false }));
      if (message.includes('(423)')) setData(previous => ({ ...previous, locked: true }));
      setError(message.includes('(410)') ? EVALUATION_CLOSED_MESSAGE
        : message.includes('(412)') ? 'Er is al een nieuwere versie van deze evaluatie opgeslagen op een ander apparaat. Sluit dit scherm en open de evaluatie opnieuw.'
        : message.includes('(409)') ? 'De vragen zijn intussen aangepast. Sluit dit scherm en open de evaluatie opnieuw.'
        : message.includes('(423)') ? EVALUATION_SUBMITTED_MESSAGE
        : message.includes('(422)') ? 'Nog niet alle vragen zijn beantwoord. Controleer je antwoorden en probeer het opnieuw.'
        : 'Opslaan is niet gelukt. Je antwoorden staan nog op dit scherm. Probeer het opnieuw.');
    } finally { pending.current = false; setBusy(false); }
  }

  function next() {
    if (step.kind === 'intro') { setIndex(i => i + 1); top(); return; }
    if (canEdit && missing(step, answers, photoSlots).length) { setShowErrors(true); return; }
    setShowErrors(false); setNotice(''); setError('');
    if (steps[index + 1]?.kind === 'done') {
      if (canEdit) setConfirming(true);
      else { setView('result'); top(); }
      return;
    }
    setIndex(i => i + 1); top();
  }

  function back() {
    if (pending.current) return;
    if (view === 'offer') { setView('result'); return; }
    if (view === 'form' && index > 0) {
      if (index === 1 && data.submittedAt) setView('result');
      else setIndex(i => i - 1);
      setShowErrors(false); top(); return;
    }
    if (router.canGoBack()) router.back(); else router.replace('/(tabs)/(pager)/home');
  }

  const isLast = steps[index + 1]?.kind === 'done';
  return <SafeAreaView className="flex-1 bg-canvas">
    <SubHeader title={view === 'offer' ? 'Vervolg van je EquiBoost traject' : 'Gezondheidsevaluatie'} onBack={back} />
    {view === 'form' && step.kind !== 'intro' && <View className="px-5 pb-2">
      <View className="h-1 overflow-hidden rounded-full bg-canvas-2"><View className="h-1 bg-teal-700" style={{ width: `${Math.round(((position + 1) / formSteps.length) * 100)}%` }} /></View>
      <View className="mt-2 flex-row justify-between"><Text className="text-[12px] text-ink-70">{step.title}</Text><Text className="text-[12px] text-ink-70">{position + 1} van {formSteps.length}</Text></View>
    </View>}
    <KeyboardViewport><KeyboardScrollView ref={scroll} contentContainerStyle={{ padding: 20, paddingBottom: 48 }} keyboardShouldPersistTaps="handled">
      {!!error && <View accessibilityRole="alert" className="mb-4 rounded-xl bg-[#FFF0EC] p-4"><Text className={HOME_NOTICE_BODY}>{error}</Text></View>}
      {!!notice && <View accessibilityRole="alert" className="mb-4 rounded-xl bg-mint-50 p-4"><Text className={HOME_NOTICE_BODY}>{notice}</Text></View>}
      {view === 'form' && <View className="gap-4">
        {data.submittedAt && <Text className={HOME_NOTICE_BODY}>{EVALUATION_SUBMITTED_MESSAGE}</Text>}
        {expired && !data.submittedAt && error !== EVALUATION_CLOSED_MESSAGE && <Text accessibilityRole="alert" className={HOME_NOTICE_BODY}>{EVALUATION_CLOSED_MESSAGE}</Text>}
        {step.kind === 'intro' ? <Intro data={data} /> : <StepView step={step} answers={answers} errors={errors} set={set} complaints={data.form.complaints}
          photos={photos} onPhotos={setPhotos} protocolId={protocolId} disabled={busy || !canEdit} />}
        {errors.length > 0 && <Text accessibilityRole="alert" className="font-semi text-[14px] text-danger">Beantwoord de gemarkeerde vragen om verder te gaan.</Text>}
        <Button title={busy ? 'Opslaan…' : step.kind === 'intro' ? 'Start de evaluatie' : isLast
          ? (canEdit ? 'Verstuur mijn gezondheidsevaluatie' : 'Terug naar je evaluatie') : 'Volgende'}
          disabled={busy || (!canEdit && !data.submittedAt)} onPress={next} />
        {canEdit && step.kind !== 'intro' && !data.submittedAt && <Button title="Concept opslaan en later verdergaan" variant="text" disabled={busy} onPress={() => void save(false)} />}
      </View>}
      {view === 'result' && <Result data={data} expired={expired} offerActive={!expired && !!data.offer}
        onAnswers={() => { setIndex(1); setView('form'); top(); }} onOffer={() => { setView('offer'); top(); }} />}
      {view === 'offer' && data.offer && <FollowUpOffer offer={data.offer} horse={data.horseName} percent={data.discountPercent}
        basePriceCents={data.basePriceCents} priceCents={data.priceCents} discountUntil={data.discountUntil} discountExpiresAt={data.discountExpiresAt} />}
    </KeyboardScrollView></KeyboardViewport>
    <EvaluationSubmitConfirmation open={confirming} onClose={() => setConfirming(false)} onConfirm={() => {
      setConfirming(false);
      void save(true);
    }} />
  </SafeAreaView>;
}

function Intro({ data }: { data: Data }) {
  const names = ['Algemene gezondheid en welzijn', 'De klachten: toen en nu', 'Hoe gingen de afgelopen maanden?', 'Is er iets veranderd?', "Foto's"];
  return <View className="gap-3">
    <View className="gap-3 rounded-[22px] bg-teal-800 p-5">
      <Text className="font-semi text-[12px] uppercase tracking-[1.4px] text-teal-100">Gezondheidsevaluatie</Text>
      <Text className="font-bold text-[24px] leading-[30px] text-white">Hoe staat {data.horseName} er nu voor?</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-teal-50">De afgelopen drie maanden heb je gericht gewerkt aan de gezondheid van {data.horseName}. Met deze evaluatie brengen we opnieuw in kaart waar jullie nu staan, en wat {data.horseName} vanaf nu nodig heeft.</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-teal-50">Het invullen duurt ongeveer 10 minuten. Je kunt tussendoor een concept opslaan.</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-teal-50">Invullen kan tot en met {evaluationDate(data.submissionUntil ?? data.discountUntil)}.</Text>
    </View>
    {names.map((name, i) => <View key={name} className="flex-row items-center gap-3 rounded-2xl bg-white p-3.5">
      <View className="h-7 w-7 items-center justify-center rounded-full bg-mint-50"><Text className="font-bold text-[13px] text-teal-800">{i + 1}</Text></View>
      <Text className="font-sans text-[14px] text-ink">{name}</Text>
    </View>)}
  </View>;
}

type PhotoProps = { photos: HealthPhoto[]; onPhotos: (photos: HealthPhoto[]) => void; protocolId: string; disabled: boolean };

function StepView({ step, answers, errors, set, complaints, ...photo }: {
  step: HealthStep; answers: HealthAnswers; errors: string[]; set: (id: string, value: HealthAnswers[string] | undefined) => void; complaints: HealthForm['complaints'];
} & PhotoProps) {
  const complaint = complaints.find(c => c.key === step.complaint);
  const questions = visibleQuestions(step, answers);
  return <View className="gap-3.5">
    <View className="gap-1.5">
      {!!step.eyebrow && <Text className="font-semi text-[11px] uppercase tracking-[2px] text-teal-700">{step.eyebrow}</Text>}
      <Text accessibilityRole="header" className="font-bold text-[24px] leading-[30px] text-teal-800">{step.heading ?? step.title}</Text>
      {!!step.lead && <Text className="font-sans text-[15px] leading-[23px] text-ink-70">{step.lead}</Text>}
    </View>
    {complaint && !!complaint.text && <View className="rounded-[22px] bg-mint-50 p-4">
      <Text className="mb-1.5 font-semi text-[12px] text-teal-800">{complaint.label} · je gaf bij de start van het traject aan:</Text>
      <Text className="font-sans text-[15px] italic leading-[22px] text-ink">“{complaint.text}”</Text>
    </View>}
    {questions.map((question, i) => {
      // A follow-up sits inside the card of the question before it.
      if (question.follow) return null;
      const follow = questions[i + 1]?.follow ? questions[i + 1] : undefined;
      if (question.type === 'note') {
        return <View key={question.id} className={`rounded-[14px] p-3.5 ${question.tone === 'alert' ? 'bg-[#FBE9E5]' : 'bg-canvas-2'}`}>
          <Text className={`font-sans text-[13px] leading-[19px] ${question.tone === 'alert' ? 'text-[#7a3324]' : 'text-ink-70'}`}>{question.label}</Text>
        </View>;
      }
      const hasError = errors.includes(question.id) || errors.includes(`${question.id}_details`) || (!!follow && errors.includes(follow.id));
      return <View key={question.id} className={`${PLAIN_CARD} border ${hasError ? 'border-danger' : 'border-transparent'}`}>
        <QuestionView question={question} answers={answers} set={set} {...photo} />
        {follow && <View className="mt-4 border-t border-dashed border-ink-15 pt-4"><QuestionView question={follow} answers={answers} set={set} {...photo} /></View>}
        {hasError && <Text className="mt-3 font-semi text-[13px] text-danger">Beantwoord deze vraag om verder te gaan.</Text>}
      </View>;
    })}
  </View>;
}

function QuestionView({ question, answers, set, photos, onPhotos, protocolId, disabled }: { question: HealthQuestion; answers: HealthAnswers; set: (id: string, value: HealthAnswers[string] | undefined) => void } & PhotoProps) {
  const value = answers[question.id];
  return <View>
    <Text className={`font-semi ${question.follow ? 'text-[14px]' : 'text-[16px]'} leading-[22px] text-ink`}>
      {question.label}{question.optional ? <Text className="font-semi text-[12px] text-teal-700">  optioneel</Text> : null}
    </Text>
    {!!question.hint && <Text className="mt-1 font-sans text-[13px] leading-[19px] text-ink-70">{question.hint}</Text>}
    {question.type === 'photos' && <EvaluationPhotos question={question} photos={photos} protocolId={protocolId} disabled={disabled} onPhotos={onPhotos}
      caption={typeof answers[`${question.id}_caption`] === 'string' ? answers[`${question.id}_caption`] as string : ''} onCaption={text => set(`${question.id}_caption`, text)} />}
    {question.type === 'choice' && <View className="mt-3 flex-row flex-wrap gap-2">
      {question.options!.map(option => <Pressable key={option} accessibilityRole="radio" accessibilityState={{ selected: value === option }} disabled={disabled}
        onPress={() => set(question.id, option)} className={chipClass(value === option)}><Text className={chipText(value === option)}>{option}</Text></Pressable>)}
    </View>}
    {question.type === 'multi' && <>
      <View className="mt-3 flex-row flex-wrap gap-2">
        {question.options!.map(option => {
          const on = Array.isArray(value) && value.includes(option);
          return <Pressable key={option} accessibilityRole="checkbox" accessibilityState={{ checked: on }} disabled={disabled}
            onPress={() => set(question.id, toggleMulti(question, value as string[] | undefined, option))} className={chipClass(on)}>
            <Text className={chipText(on)}>{on ? '✓ ' : ''}{option}</Text></Pressable>;
        })}
      </View>
      {question.details && Array.isArray(value) && value.filter(o => o !== question.none).map(option => {
        const details = (answers[`${question.id}_details`] ?? {}) as Record<string, string>;
        return <View key={option} className="mt-4">
          <Text className="font-semi text-[13px] text-ink">{option === 'Overig' ? 'Overig, namelijk' : option}</Text>
          <KeyboardTextInput accessibilityLabel={`Toelichting ${option}`} placeholder="Licht kort toe" maxLength={1000} value={details[option] ?? ''} editable={!disabled}
            onChangeText={text => set(`${question.id}_details`, { ...details, [option]: text })} className="mt-2 rounded-[14px] border border-ink-15 bg-canvas p-3 font-sans text-[15px] text-ink" />
        </View>;
      })}
    </>}
    {question.type === 'text' && <KeyboardTextInput accessibilityLabel={question.label} multiline numberOfLines={4} textAlignVertical="top" maxLength={5000} editable={!disabled}
      placeholder={question.placeholder ?? 'Typ je antwoord'} value={typeof value === 'string' ? value : ''} onChangeText={text => set(question.id, text)} className={INPUT} />}
    {question.type === 'scale' && <>
      <View className="mt-3 flex-row justify-between gap-1">
        {Array.from({ length: 11 }, (_, n) => <Pressable key={n} accessibilityRole="radio" accessibilityLabel={`${n} van 10`} accessibilityState={{ selected: value === n }} disabled={disabled}
          onPress={() => set(question.id, n)} className={`aspect-square flex-1 items-center justify-center rounded-[10px] border ${value === n ? 'border-teal-800 bg-teal-800' : 'border-ink-15 bg-white'}`}>
          <Text className={`font-sans text-[14px] ${value === n ? 'text-white' : 'text-ink'}`}>{n}</Text></Pressable>)}
      </View>
      <View className="mt-1.5 flex-row justify-between"><Text className="text-[12px] text-ink-70">0 · afwezig</Text><Text className="text-[12px] text-ink-70">10 · zeer ernstig</Text></View>
    </>}
    {question.type === 'matrix' && question.rows!.map(row => {
      const current = ((value ?? {}) as Record<string, string>)[row.id];
      return <View key={row.id} className="mt-3 border-t border-ink-8 pt-3">
        <Text className="font-semi text-[14px] text-ink">{row.label}</Text>
        <View className="mt-2 flex-row flex-wrap gap-1.5">
          {question.options!.map(option => <Pressable key={option} accessibilityRole="radio" accessibilityLabel={`${row.label}: ${option}`} accessibilityState={{ selected: current === option }} disabled={disabled}
            onPress={() => set(question.id, { ...((value ?? {}) as Record<string, string>), [row.id]: option })}
            className={`rounded-[10px] border px-2.5 py-2 ${current === option ? 'border-teal-800 bg-teal-800' : 'border-ink-15 bg-white'}`}>
            <Text className={`font-sans text-[12.5px] ${current === option ? 'text-white' : 'text-ink'}`}>{option}</Text></Pressable>)}
        </View>
      </View>;
    })}
  </View>;
}

function Result({ data, expired, offerActive, onAnswers, onOffer }: {
  data: Data; expired: boolean; offerActive: boolean; onAnswers: () => void; onOffer: () => void;
}) {
  const horse = data.horseName;
  const advice = data.advice;
  const answersLink = <Pressable accessibilityRole="button" onPress={onAnswers} className="min-h-[44px] justify-center">
    <Text className={HOME_NOTICE_LINK}>Bekijk je antwoorden →</Text>
  </Pressable>;
  if (!advice) return <View className="gap-4">
    <View className="gap-2 rounded-[22px] bg-canvas-2 p-5">
      <Text className="font-semi text-[11px] uppercase tracking-[2px] text-ink-70">Ontvangen</Text>
      <Text className="font-bold text-[24px] leading-[30px] text-ink">Dank je wel! Je evaluatie is ontvangen</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-ink-70">We bekijken je antwoorden zorgvuldig en brengen de gezondheid van {horse} opnieuw in kaart. Je persoonlijke advies staat hier binnenkort voor je klaar. Je ontvangt een melding zodra het er is.</Text>
      {!expired && <Text className={HOME_NOTICE_BODY}>Een eventuele vervolgkorting geldt tot en met {evaluationDate(data.discountUntil)}.</Text>}
    </View>
    {answersLink}
    <Button title="Terug naar home" onPress={() => router.replace('/(tabs)/(pager)/home')} />
  </View>;
  if (advice.outcome === 'follow_up') return <View className="gap-4">
    <View className="gap-2 rounded-[22px] bg-[#E5F5EC] p-5">
      <Text className="font-semi text-[11px] uppercase tracking-[2px] text-ink-70">Jouw vervolgadvies</Text>
      <Text className="font-bold text-[24px] leading-[30px] text-ink">{horse} heeft baat bij verdere ondersteuning</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-ink-70">De afgelopen maanden heb je gewerkt aan de gezondheid van {horse}. Uit jouw evaluatie komen nog een aantal aandachtspunten naar voren die verdere ondersteuning verdienen.</Text>
    </View>
    {(advice.reasons.length > 0 || !!advice.improvements) && <View className="gap-2">
      <Text className="font-bold text-[16px] text-ink">Waarom adviseren we een vervolgtraject?</Text>
      {!!advice.improvements && <Text className="font-sans text-[15px] leading-[23px] text-ink-70">{advice.improvements}{advice.reasons.length ? ' Tegelijk zien we nog deze aandachtspunten:' : ''}</Text>}
      {advice.reasons.map(reason => <View key={reason} className="flex-row gap-2"><Text className="font-sans text-[15px] leading-[23px] text-ink">•</Text><Text className="flex-1 font-sans text-[15px] leading-[23px] text-ink">{reason}</Text></View>)}
    </View>}
    <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Met een vervolgtraject bouwen we voort op de afgelopen maanden, met aandacht voor wat {horse} op dit moment nodig heeft om zich verder te ontwikkelen en zo comfortabel en vitaal mogelijk te functioneren.</Text>
    <Text className="font-bold text-[15px] leading-[23px] text-ink">Samen zetten we de volgende stap in de gezondheid van {horse}.</Text>
    {offerActive ? <Button title="Bekijk het vervolgtraject →" variant="deep" onPress={onOffer} /> : <Button title="Terug naar home" onPress={() => router.replace('/(tabs)/(pager)/home')} />}
    {answersLink}
  </View>;
  return <View className="gap-4">
    <View className="gap-2 rounded-[22px] bg-[#E5F5EC] p-5">
      <Text className="font-semi text-[11px] uppercase tracking-[2px] text-ink-70">Jouw advies</Text>
      <Text className="font-bold text-[24px] leading-[30px] text-ink">{horse} is stabiel</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Uit jouw evaluatie komt naar voren dat {horse} stabiel functioneert en dat er op dit moment geen belangrijke aandachtspunten zijn.</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Een vervolgtraject lijkt op dit moment niet nodig. De focus ligt nu op het behouden van de huidige gezondheid en het welzijn van {horse}.</Text>
    </View>
    <Text className="font-bold text-[16px] text-ink">Hoe nu verder?</Text>
    <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Blijf aandacht besteden aan een optimaal voedingspatroon, passende huisvesting, voldoende vrije beweging en het mentale welzijn van {horse}. Dit vormt de basis voor een goede gezondheid, ook wanneer er geen klachten zijn.</Text>
    <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Je kunt {horse} daarnaast passende kruiden ter vrije selectie blijven aanbieden, afgestemd op het seizoen en zijn individuele behoeften. In de bibliotheek van EquiApp vind je meer informatie over welke kruiden je hiervoor veilig kunt aanbieden.</Text>
    <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Blijf goed observeren hoe {horse} zich voelt en functioneert. De behoeften van een paard kunnen gedurende het jaar veranderen, bijvoorbeeld door de seizoenen, veranderingen in het management of het ouder worden.</Text>
    <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Merk je dat er opnieuw klachten ontstaan of heb je twijfels over zijn gezondheid? Dan kun je altijd opnieuw een EquiBoost traject aanvragen, dan gaan we verder waar we gebleven waren.</Text>
    <Button title="Bekijk de bibliotheek" variant="deep" onPress={() => router.replace('/(tabs)/(pager)/library')} />
    {answersLink}
  </View>;
}
