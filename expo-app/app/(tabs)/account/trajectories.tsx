import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, Text, View } from 'react-native';
import { router } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';
import { SubHeader } from '@/components/ui/SubHeader';
import { Button } from '@/components/ui/Button';
import { useCurrentHorseId, useHorsesByOwner } from '@/db/hooks';
import { dashboardRequest, deviceTimezone } from '@/hooks/useHorseDashboard';
import { evaluationDate } from '@/lib/protocol-evaluation';
import { HOME_NOTICE_LINK, PLAIN_CARD } from '@/components/ui/styles';

type Trajectory = {
  id: string; number: number; title: string; startedOn: string | null; endsOn: string | null; current: boolean;
  evaluationSubmitted: boolean; advice: 'stable' | 'follow_up' | null;
  phases: { title: string; weeks: { from: number; to: number } | null; products: string[] }[];
};

const period = (t: Trajectory) => t.current ? `${t.startedOn ? evaluationDate(t.startedOn) : 'Nog niet gestart'} – nu`
  : [t.startedOn, t.endsOn].map(d => d ? evaluationDate(d) : '?').join(' – ');

/** "Eerdere trajecten": per horse the EquiBoost plans with a short summary of their phases. */
export default function TrajectoriesScreen() {
  const horses = useHorsesByOwner().filter(h => h.status !== 'archived');
  const current = useCurrentHorseId();
  const [horseId, setHorseId] = useState<string>(current);
  const selected = horses.find(h => h.id === horseId) ?? horses[0];
  const [data, setData] = useState<{ horseId: string; trajectories: Trajectory[] } | null>(null);
  const [error, setError] = useState(''), [retry, setRetry] = useState(0);
  useEffect(() => {
    if (!selected?.id) return;
    let active = true;
    setError(''); setData(null);
    const query = new URLSearchParams({ timezone: deviceTimezone() });
    dashboardRequest(`/api/horses/${selected.id}/trajectories?${query}`)
      .then((result: { trajectories: Trajectory[] }) => { if (active) setData({ horseId: selected.id as string, trajectories: result.trajectories }); })
      .catch(() => { if (active) setError('De trajecten konden niet worden geladen. Controleer je verbinding en probeer het opnieuw.'); });
    return () => { active = false; };
  }, [selected?.id, retry]);
  const name = String(selected?.name ?? '');
  const list = data?.horseId === selected?.id ? data.trajectories : null;
  const finished = list?.filter(t => !t.current) ?? [];
  return <SafeAreaView className="flex-1 bg-canvas">
    <SubHeader title="Eerdere trajecten" onBack={() => router.canGoBack() ? router.back() : router.replace('/(tabs)/account')} />
    <ScrollView contentContainerStyle={{ padding: 20, paddingBottom: 48 }}>
      {horses.length > 1 && <View className="mb-4 flex-row flex-wrap gap-2">
        {horses.map(h => {
          const on = h.id === selected?.id;
          return <Pressable key={h.id as string} accessibilityRole="tab" accessibilityState={{ selected: on }} onPress={() => setHorseId(h.id as string)}
            className={`min-h-[40px] justify-center rounded-full border px-4 ${on ? 'border-teal-800 bg-teal-800' : 'border-ink-15 bg-white'}`}>
            <Text className={`font-semi text-[14px] ${on ? 'text-white' : 'text-ink'}`}>{String(h.name ?? '')}</Text>
          </Pressable>;
        })}
      </View>}
      {!selected && <Text className="font-sans text-[15px] text-ink-70">Voeg eerst een paard toe.</Text>}
      {!!selected && <Text className="mb-4 font-sans text-[15px] leading-[23px] text-ink-70">Een overzicht van de EquiBoost trajecten van {name}. Het huidige traject vind je onder Protocol.</Text>}
      {!!error && <View className="gap-3 rounded-xl bg-[#FFF0EC] p-4"><Text className="font-sans text-[14px] text-ink">{error}</Text><Button title="Opnieuw proberen" onPress={() => setRetry(n => n + 1)} /></View>}
      {!!selected && !list && !error && <ActivityIndicator color="#18BAB0" />}
      {list && list.filter(t => t.current).map(t => <View key={t.id} className={`mb-4 ${PLAIN_CARD}`}>
        <View className="flex-row items-start justify-between gap-2">
          <View className="flex-1"><Text className="font-bold text-[16px] text-ink">EquiBoost traject {t.number}</Text><Text className="mt-0.5 text-[13px] text-ink-70">{period(t)}</Text></View>
          <View className="rounded-full bg-mint-50 px-2.5 py-1"><Text className="font-bold text-[12px] text-teal-700">Loopt nu</Text></View>
        </View>
        <Text className="mt-2.5 text-[13px] text-ink-70">Je huidige herstelplan staat onder Protocol.</Text>
      </View>)}
      {list && !finished.length && <View className={PLAIN_CARD}><Text className="font-sans text-[14px] text-ink-70">{name} heeft nog geen afgerond EquiBoost traject.</Text></View>}
      {finished.map(t => <View key={t.id} className={`mb-4 ${PLAIN_CARD}`}>
        <View className="flex-row items-start justify-between gap-2">
          <View className="flex-1"><Text className="font-bold text-[16px] text-ink">EquiBoost traject {t.number}</Text><Text className="mt-0.5 text-[13px] text-ink-70">{period(t)}</Text></View>
          {!!t.advice && <View className={`rounded-full px-2.5 py-1 ${t.advice === 'stable' ? 'bg-[#E5F5EC]' : 'bg-mint-50'}`}>
            <Text className="font-bold text-[12px] text-teal-700">{t.advice === 'stable' ? 'Paard is stabiel' : 'Vervolg aanbevolen'}</Text></View>}
        </View>
        {t.phases.map(phase => <View key={phase.title} className="mt-3 border-t border-ink-8 pt-3">
          <Text className="font-semi text-[14px] text-ink">{phase.title}</Text>
          {!!phase.weeks && <Text className="text-[12px] text-ink-70">Week {phase.weeks.from}{phase.weeks.to !== phase.weeks.from ? ` – ${phase.weeks.to}` : ''}</Text>}
          {phase.products.length > 0 && <View className="mt-2 flex-row flex-wrap gap-1.5">
            {phase.products.map(product => <View key={product} className="rounded-full bg-canvas-2 px-2.5 py-1"><Text className="text-[12px] text-ink">{product}</Text></View>)}
          </View>}
        </View>)}
        <View className="mt-3.5 flex-row flex-wrap gap-x-4 gap-y-2">
          {t.evaluationSubmitted && <Pressable accessibilityRole="link" onPress={() => router.push({ pathname: '/protocol-evaluation' as never, params: { protocolId: t.id } })}>
            <Text className={HOME_NOTICE_LINK}>Bekijk gezondheidsevaluatie →</Text></Pressable>}
          <Pressable accessibilityRole="link" onPress={() => router.push({ pathname: '/protocol-advice' as never, params: { protocolId: t.id, horseName: name } })}>
            <Text className={HOME_NOTICE_LINK}>Bekijk adviezen van toen →</Text></Pressable>
        </View>
      </View>)}
    </ScrollView>
  </SafeAreaView>;
}
