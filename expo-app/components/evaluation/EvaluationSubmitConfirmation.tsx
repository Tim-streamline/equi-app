import { Text, View } from 'react-native';
import { Button } from '@/components/ui/Button';
import { Sheet } from '@/components/ui/Sheet';

export function EvaluationSubmitConfirmation({ open, onClose, onConfirm }: {
  open: boolean; onClose: () => void; onConfirm: () => void;
}) {
  return <Sheet open={open} onClose={onClose} heightFraction={0.6}>
    <View className="gap-3" accessibilityViewIsModal>
      <Text accessibilityRole="header" className="font-bold text-[22px] text-ink">Evaluatie verzenden?</Text>
      <Text className="font-sans text-[15px] leading-[23px] text-ink-70">Je evaluatie wordt verzonden en kan niet meer worden aangepast.</Text>
      <Button title="Verzenden" onPress={onConfirm} />
      <Button title="Annuleren" variant="text" onPress={onClose} />
    </View>
  </Sheet>;
}
