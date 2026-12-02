import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, Text, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';
import { SubHeader } from '@/components/ui/SubHeader';
import { Button } from '@/components/ui/Button';
import { CareAdvice } from '@/components/protocol/CareAdvice';
import { dashboardRequest, deviceTimezone } from '@/hooks/useHorseDashboard';
import type { DashboardProtocol } from '@/lib/horse-dashboard';
import { Nutrition } from '@/app/(tabs)/(pager)/protocol';

/** The nutrition and care advice of an earlier plan, to read back ("Bekijk adviezen van toen"). */
export default function ProtocolAdviceScreen() {
  const { protocolId, horseName } = useLocalSearchParams<{ protocolId: string; horseName?: string }>();
  type Advice = Pick<DashboardProtocol, 'title' | 'nutrition' | 'management' | 'movement'>;
  const [protocol, setProtocol] = useState<Advice | null>(null);
  const [tab, setTab] = useState<'voeding' | 'zorg'>('voeding');
  const [error, setError] = useState(''), [retry, setRetry] = useState(0);
  useEffect(() => {
    let active = true;
    setError(''); setProtocol(null);
    const query = new URLSearchParams({ timezone: deviceTimezone() });
    dashboardRequest(`/api/protocols/${protocolId}/advice?${query}`)
      .then((result: { protocol: Advice }) => { if (active) setProtocol(result.protocol); })
      .catch(() => { if (active) setError('De adviezen konden niet worden geladen. Controleer je verbinding en probeer het opnieuw.'); });
    return () => { active = false; };
  }, [protocolId, retry]);
  return <SafeAreaView className="flex-1 bg-canvas">
    <SubHeader title="Adviezen van toen" onBack={() => router.canGoBack() ? router.back() : router.replace('/(tabs)/account/trajectories' as never)} />
    <ScrollView contentContainerStyle={{ padding: 20, paddingBottom: 48 }}>
      <Text className="mb-4 font-sans text-[15px] leading-[23px] text-ink-70">De adviezen uit {protocol?.title ?? 'dit traject'}{horseName ? ` van ${horseName}` : ''}, zoals ze toen golden. Je huidige adviezen vind je onder Protocol.</Text>
      <View className="mb-4 flex-row gap-2">
        {(['voeding', 'zorg'] as const).map(key => <Pressable key={key} accessibilityRole="tab" accessibilityState={{ selected: tab === key }} onPress={() => setTab(key)}
          className={`min-h-[40px] flex-1 items-center justify-center rounded-full border ${tab === key ? 'border-teal-800 bg-teal-800' : 'border-ink-15 bg-white'}`}>
          <Text className={`font-semi text-[14px] ${tab === key ? 'text-white' : 'text-ink'}`}>{key === 'voeding' ? 'Voeding' : 'Zorg'}</Text>
        </Pressable>)}
      </View>
      {!!error && <View className="gap-3 rounded-xl bg-[#FFF0EC] p-4"><Text className="font-sans text-[14px] text-ink">{error}</Text><Button title="Opnieuw proberen" onPress={() => setRetry(n => n + 1)} /></View>}
      {!protocol && !error && <ActivityIndicator color="#18BAB0" />}
      {protocol && tab === 'voeding' && <Nutrition nutrition={protocol.nutrition} hasPlus />}
      {protocol && tab === 'zorg' && <CareAdvice protocol={protocol} />}
    </ScrollView>
  </SafeAreaView>;
}
