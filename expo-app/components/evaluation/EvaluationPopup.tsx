import { useEffect, useState } from 'react';
import { Modal, Pressable, Text, View } from 'react-native';
import { router } from 'expo-router';
import { Button } from '@/components/ui/Button';
import { evaluationDate } from '@/lib/protocol-evaluation';

type Due = { id: string; horseId: string; horseName?: string; evaluation?: {
  available?: boolean; submitted?: boolean; endsOn?: string | null; daysRemaining?: number | null; completed?: boolean;
  submissionUntil?: string | null; discountUntil?: string | null;
} | null };

// Once per start of the app: wegklikken holds until the app is opened again.
let shownThisLaunch = false;

export function EvaluationPopup({ cards, onOpen }: { cards: Due[]; onOpen: (card: Due) => void }) {
  const pending = cards.filter(card => card.evaluation?.available && !card.evaluation.submitted);
  const dueId = pending[0]?.id;
  const [cardId, setCardId] = useState<string | null>(null);
  useEffect(() => {
    if (dueId && !shownThisLaunch) { shownThisLaunch = true; setCardId(dueId); }
  }, [dueId]);
  const card = pending.find(item => item.id === cardId);
  if (!card) return null;
  const horse = card.horseName || 'je paard';
  const deadline = card.evaluation?.submissionUntil ?? card.evaluation?.discountUntil;
  const endDate = card.evaluation?.endsOn;
  const completed = card.evaluation?.completed || (card.evaluation?.daysRemaining ?? 0) < 0;
  const close = () => setCardId(null);
  return <Modal visible transparent animationType="slide" onRequestClose={close}>
    <View style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(11,42,41,0.45)' }}>
      <Pressable accessibilityRole="button" accessibilityLabel="Later invullen" onPress={close} style={{ flex: 1 }} />
      <View accessibilityViewIsModal className="w-full self-center rounded-t-[28px] bg-canvas px-6 pb-8 pt-3" style={{ maxWidth: 560 }}>
        <View className="mb-4 h-1 w-10 self-center rounded-full bg-ink-15" />
        <View className="mb-3 h-14 w-14 items-center justify-center rounded-[18px] bg-mint-50"><Text className="text-[28px]">🐴</Text></View>
        <Text accessibilityRole="header" className="font-bold text-[22px] leading-[28px] text-teal-800">Hoe staat {horse} er nu voor?</Text>
        <Text className="mt-2 font-sans text-[15px] leading-[23px] text-ink-70">
          {completed ? 'Jullie EquiBoost-traject is afgerond. ' : endDate ? `Jullie EquiBoost-traject loopt op ${evaluationDate(endDate)} af. ` : ''}Met een korte gezondheidsevaluatie brengen we in kaart waar jullie nu staan en wat {horse} vanaf nu nodig heeft.
        </Text>
        <View className="mb-5 mt-3 flex-row flex-wrap gap-x-4 gap-y-1">
          <Text className="font-sans text-[13px] text-ink-70">⏱ Ongeveer 10 minuten</Text>
          {!!deadline && <Text className="font-sans text-[13px] text-ink-70">📅 Uiterlijk {evaluationDate(deadline)}</Text>}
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
