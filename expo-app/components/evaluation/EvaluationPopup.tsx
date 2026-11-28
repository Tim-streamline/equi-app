import { useEffect, useState } from 'react';
import { Modal, Pressable, Text, View } from 'react-native';
import { router } from 'expo-router';
import { Button } from '@/components/ui/Button';
import { evaluationDate } from '@/lib/protocol-evaluation';

type Due = { id: string; horseId: string; horseName?: string; evaluation?: { available?: boolean; submitted?: boolean; endsOn?: string | null } | null };

// Once per start of the app: wegklikken holds until the app is opened again.
let shownThisLaunch = false;

/** The deadline in the mails: seven days after the evaluation opened (fourteen days before the last day). */
export function evaluationDeadline(endsOn: string) {
  const d = new Date(`${endsOn}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() - 7);
  return d.toISOString().slice(0, 10);
}

export function EvaluationPopup({ cards, onOpen }: { cards: Due[]; onOpen: (card: Due) => void }) {
  const due = cards.find(card => card.evaluation?.available && !card.evaluation.submitted);
  const [card, setCard] = useState<Due | null>(null);
  useEffect(() => {
    if (due && !shownThisLaunch) { shownThisLaunch = true; setCard(due); }
  }, [due?.id]);
  if (!card) return null;
  const horse = card.horseName || 'je paard';
  const close = () => setCard(null);
  return <Modal visible transparent animationType="slide" onRequestClose={close}>
    <View style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(11,42,41,0.45)' }}>
      <Pressable accessibilityRole="button" accessibilityLabel="Later invullen" onPress={close} style={{ flex: 1 }} />
      <View accessibilityViewIsModal className="w-full self-center rounded-t-[28px] bg-canvas px-6 pb-8 pt-3" style={{ maxWidth: 560 }}>
        <View className="mb-4 h-1 w-10 self-center rounded-full bg-ink-15" />
        <View className="mb-3 h-14 w-14 items-center justify-center rounded-[18px] bg-mint-50"><Text className="text-[28px]">🐴</Text></View>
        <Text accessibilityRole="header" className="font-bold text-[22px] leading-[28px] text-teal-800">Hoe staat {horse} er nu voor?</Text>
        <Text className="mt-2 font-sans text-[15px] leading-[23px] text-ink-70">
          {card.evaluation?.endsOn ? `Jullie EquiBoost traject loopt op ${evaluationDate(card.evaluation.endsOn)} af. ` : ''}Met een korte gezondheidsevaluatie brengen we in kaart waar jullie nu staan en wat {horse} vanaf nu nodig heeft.
        </Text>
        <View className="mb-5 mt-3 flex-row flex-wrap gap-x-4 gap-y-1">
          <Text className="font-sans text-[13px] text-ink-70">⏱ Ongeveer 10 minuten</Text>
          {!!card.evaluation?.endsOn && <Text className="font-sans text-[13px] text-ink-70">📅 Uiterlijk {evaluationDate(evaluationDeadline(card.evaluation.endsOn))}</Text>}
        </View>
        <Button title="Start de gezondheidsevaluatie" onPress={() => { close(); onOpen(card); }} />
        <Button title="Later invullen" variant="text" onPress={close} />
        <Text className="text-center font-sans text-[13px] text-ink-70">Je vindt de evaluatie ook op je startscherm.</Text>
      </View>
    </View>
  </Modal>;
}

/** Opens the evaluation of a card, with its horse selected. */
export const openEvaluation = (protocolId: string) => router.push({ pathname: '/protocol-evaluation' as never, params: { protocolId } });
