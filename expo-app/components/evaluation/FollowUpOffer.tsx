import { useEffect, useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { ChevronDown, ChevronUp } from 'lucide-react-native';
import { Button } from '@/components/ui/Button';
import { evaluationDate, evaluationMoney } from '@/lib/protocol-evaluation';
import { PLAIN_CARD } from '@/components/ui/styles';

export type OfferContent = {
  heroEyebrow: string; heroTitle: string; heroLead: string; heroBody: string; achievedTitle: string; workTitle: string;
  includesTitle: string; includes: string[]; priceLabel: string; priceNote: string; stepsTitle: string;
  steps: { title: string; body: string }[]; faqTitle: string; faqs: { question: string; answer: string }[]; button: string; unavailable: string;
};
export type Offer = { content: OfferContent; achieved: string[]; work: string[] };

/** Fills in [paard] and [korting]. */
export const offerText = (text: string, horse: string, percent: number) => text.split('[paard]').join(horse).split('[korting]').join(String(percent));

/** Days, hours and minutes left until the end of the last discount day (Amsterdam). */
export function countdown(until: string, now = new Date()) {
  const end = new Date(`${until}T23:59:59+01:00`);
  const minutes = Math.max(0, Math.floor((end.getTime() - now.getTime()) / 60000));
  return { days: Math.floor(minutes / 1440), hours: Math.floor((minutes % 1440) / 60), minutes: minutes % 60 };
}

function Faq({ question, answer }: { question: string; answer: string }) {
  const [open, setOpen] = useState(false);
  return <View className="border-t border-ink-8 py-3">
    <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(v => !v)} className="flex-row items-start gap-2">
      <Text className="flex-1 font-semi text-[15px] leading-[22px] text-ink">{question}</Text>
      {open ? <ChevronUp size={18} color="#106E6D" /> : <ChevronDown size={18} color="#106E6D" />}
    </Pressable>
    {open && <Text className="mt-2 font-sans text-[15px] leading-[22px] text-ink-70">{answer}</Text>}
  </View>;
}

function Bullets({ items, color }: { items: string[]; color: string }) {
  return <View className="mt-2 gap-2">
    {items.map(item => <View key={item} className="flex-row gap-3">
      <View style={{ width: 7, height: 7, borderRadius: 4, backgroundColor: color, marginTop: 8 }} />
      <Text className="flex-1 font-sans text-[15px] leading-[22px] text-ink">{item}</Text>
    </View>)}
  </View>;
}

export function FollowUpOffer({ offer, horse, percent, basePriceCents, priceCents, discountUntil }: {
  offer: Offer; horse: string; percent: number; basePriceCents: number; priceCents: number; discountUntil: string;
}) {
  const t = (text: string) => offerText(text, horse, percent);
  const c = offer.content;
  const [left, setLeft] = useState(() => countdown(discountUntil));
  const [pressed, setPressed] = useState(false);
  useEffect(() => { const timer = setInterval(() => setLeft(countdown(discountUntil)), 30000); return () => clearInterval(timer); }, [discountUntil]);
  return <View className="gap-4">
    <View className="gap-2.5 rounded-[22px] bg-teal-800 p-5">
      <Text className="font-semi text-[12px] uppercase tracking-[1.4px] text-mint-200">{t(c.heroEyebrow)}</Text>
      <Text accessibilityRole="header" className="font-bold text-[26px] leading-[31px] text-white">{t(c.heroTitle)}</Text>
      {!!c.heroLead && <Text className="font-bold text-[15px] leading-[23px] text-white">{t(c.heroLead)}</Text>}
      {t(c.heroBody).split(/\n\s*\n/).filter(Boolean).map(paragraph => <Text key={paragraph} className="font-sans text-[15px] leading-[23px] text-mint-50">{paragraph}</Text>)}
    </View>
    {(offer.achieved.length > 0 || offer.work.length > 0) && <View className={PLAIN_CARD}>
      {offer.achieved.length > 0 && <><Text className="font-bold text-[17px] text-ink">{t(c.achievedTitle)}</Text>
        <Text className="mt-1 font-sans text-[13px] text-ink-70">Uit jouw gezondheidsevaluatie:</Text>
        <Bullets items={offer.achieved} color="#18BAB0" /></>}
      {offer.work.length > 0 && <><Text className={`${offer.achieved.length ? 'mt-4' : ''} font-bold text-[17px] text-ink`}>{t(c.workTitle)}</Text>
        <Bullets items={offer.work} color="#5C9F9D" /></>}
    </View>}
    <View className={PLAIN_CARD}>
      <Text className="font-bold text-[17px] text-ink">{t(c.includesTitle)}</Text>
      <View className="mt-3 gap-2.5">{c.includes.map(item => <View key={item} className="flex-row gap-2.5">
        <Text className="font-bold text-[15px] text-mint-600">✓</Text><Text className="flex-1 font-sans text-[15px] leading-[22px] text-ink">{t(item)}</Text>
      </View>)}</View>
    </View>
    <View className={PLAIN_CARD}>
      <View accessibilityLabel={`${percent}% korting`} className="absolute right-4 top-4 h-[92px] w-[92px] items-center justify-center rounded-full bg-mint-500" style={{ transform: [{ rotate: '10deg' }] }}>
        <Text className="font-bold text-[30px] leading-[32px] text-teal-900">{percent}%</Text>
        <Text className="font-semi text-[14px] text-teal-900">korting</Text>
      </View>
      <Text className="pr-[100px] font-semi text-[12px] uppercase tracking-[1.4px] text-mint-600">{t(c.priceLabel)}</Text>
      <Text className="mt-2.5 font-sans text-[15px] text-ink-70 line-through">{evaluationMoney(basePriceCents)}</Text>
      <Text className="font-bold text-[32px] leading-[38px] text-teal-700">{evaluationMoney(priceCents)} <Text className="font-sans text-[15px] text-ink">voor 3 maanden</Text></Text>
      <View className="mt-3 self-start rounded-full bg-mint-50 px-3 py-1.5">
        <Text className="font-semi text-[14px] text-teal-600">{t(c.priceNote)} · t/m {evaluationDate(discountUntil)}</Text>
      </View>
      <View className="mt-3.5 flex-row gap-2">
        {([[left.days, 'dagen'], [left.hours, 'uur'], [left.minutes, 'min']] as const).map(([value, label]) =>
          <View key={label} className="flex-1 items-center rounded-[14px] bg-canvas py-2"><Text className="font-bold text-[20px] text-teal-700">{value}</Text><Text className="text-[12px] text-ink-70">{label}</Text></View>)}
      </View>
    </View>
    <View className={PLAIN_CARD}>
      <Text className="font-bold text-[17px] text-ink">{t(c.stepsTitle)}</Text>
      <View className="mt-3 gap-3.5">{c.steps.map((step, i) => <View key={step.title} className="flex-row gap-3">
        <View className="h-7 w-7 items-center justify-center rounded-full bg-mint-50"><Text className="font-bold text-[14px] text-teal-600">{i + 1}</Text></View>
        <View className="flex-1"><Text className="font-semi text-[16px] text-ink">{t(step.title)}</Text><Text className="font-sans text-[15px] leading-[22px] text-ink-70">{t(step.body)}</Text></View>
      </View>)}</View>
    </View>
    <View className={PLAIN_CARD}>
      <Text className="mb-1 font-bold text-[17px] text-ink">{t(c.faqTitle)}</Text>
      {c.faqs.map(faq => <Faq key={faq.question} question={t(faq.question)} answer={t(faq.answer)} />)}
    </View>
    <Button title={t(c.button)} onPress={() => setPressed(true)} />
    {pressed && <View accessibilityRole="alert" className="rounded-[14px] bg-mint-50 p-4"><Text className="font-sans text-[14px] leading-[21px] text-ink">{t(c.unavailable)}</Text></View>}
    <Text className="text-center font-sans text-[13px] text-ink-70">{evaluationMoney(priceCents)} in plaats van {evaluationMoney(basePriceCents)} · aanbod geldig t/m {evaluationDate(discountUntil)}</Text>
  </View>;
}
