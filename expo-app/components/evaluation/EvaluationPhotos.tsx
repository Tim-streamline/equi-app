import { useEffect, useState } from 'react';
import { ActivityIndicator, Image, Platform, Pressable, Text, View } from 'react-native';
import { Camera, Check, ChevronDown, ChevronUp } from 'lucide-react-native';
import { getApiBaseUrl } from '@/db/auth';
import { getOrMintToken } from '@/db/connector';
import { launchImageLibraryAsync } from '@/lib/intake/attachments/image-picker';
import { KeyboardTextInput } from '@/components/ui/KeyboardForm';
import type { HealthPhoto, HealthQuestion } from '@/lib/health-evaluation';

/** A photo of the evaluation, loaded with the login token (a web page cannot send it with a plain image). */
function PhotoImage({ url }: { url: string }) {
  const [source, setSource] = useState<{ uri: string; headers?: Record<string, string> }>();
  useEffect(() => {
    let active = true, objectUrl: string | undefined;
    void (async () => {
      const token = await getOrMintToken();
      if (!token || !active) return;
      if (Platform.OS === 'web') {
        const response = await fetch(`${getApiBaseUrl()}${url}`, { headers: { Authorization: `Bearer ${token}` } });
        if (!response.ok || !active) return;
        objectUrl = URL.createObjectURL(await response.blob());
        setSource({ uri: objectUrl });
      } else setSource({ uri: `${getApiBaseUrl()}${url}`, headers: { Authorization: `Bearer ${token}` } });
    })().catch(() => {});
    return () => { active = false; if (objectUrl) URL.revokeObjectURL(objectUrl); };
  }, [url]);
  return source ? <Image source={source} resizeMode="cover" style={{ width: 64, height: 64, borderRadius: 10 }} accessibilityIgnoresInvertColors />
    : <View style={{ width: 64, height: 64, borderRadius: 10 }} className="items-center justify-center bg-canvas-2"><Camera size={20} color="#108A82" /></View>;
}

function Instructions({ text }: { text: string }) {
  const [open, setOpen] = useState(true);
  return <View className="my-3 rounded-[17px] border border-ink-8 bg-[#FAF8F5] p-4">
    <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(v => !v)} className="flex-row items-center gap-2">
      <Camera size={17} color="#128C85" />
      <Text className="flex-1 font-semi text-[13px] text-[#174B49]">Zo maak je de foto</Text>
      {open ? <ChevronUp size={17} color="#128C85" /> : <ChevronDown size={17} color="#128C85" />}
    </Pressable>
    {open && <View className="mt-3 flex-row items-start gap-2">
      <Check size={17} color="#18B6AA" style={{ marginTop: 2 }} />
      <Text className="flex-1 text-[14px] leading-[22px] text-ink-70">{text}</Text>
    </View>}
  </View>;
}

export function EvaluationPhotos({ question, photos, protocolId, disabled, caption, onCaption, onPhotos }: {
  question: HealthQuestion; photos: HealthPhoto[]; protocolId: string; disabled: boolean;
  caption: string; onCaption: (text: string) => void; onPhotos: (photos: HealthPhoto[]) => void;
}) {
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState('');
  async function upload(slot: string) {
    if (busy || disabled) return;
    setError('');
    try {
      const picked = await launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.85, allowsMultipleSelection: false });
      if (picked.canceled || !picked.assets?.length) return;
      setBusy(slot);
      const asset = picked.assets[0] as { uri: string; fileName?: string | null; mimeType?: string; file?: File };
      const body = new FormData();
      body.append('slot', slot);
      if (asset.file) body.append('file', asset.file, asset.fileName ?? `${slot}.jpg`);
      else body.append('file', { uri: asset.uri, name: asset.fileName ?? `${slot}.jpg`, type: asset.mimeType ?? 'image/jpeg' } as unknown as Blob);
      const token = await getOrMintToken();
      const response = await fetch(`${getApiBaseUrl()}/api/protocols/${protocolId}/evaluation/photos`, {
        method: 'POST', headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, body,
      });
      if (!response.ok) throw new Error(response.status === 422 ? 'Deze foto kon niet worden gebruikt. Kies een foto (jpg, png of webp) van maximaal 15 MB.' : 'Uploaden is niet gelukt. Probeer het opnieuw.');
      onPhotos((await response.json()).photos);
    } catch (failure) {
      setError(failure instanceof Error && failure.message ? failure.message : 'Uploaden is niet gelukt. Probeer het opnieuw.');
    } finally { setBusy(null); }
  }
  const complaintPhoto = (question.slots ?? []).some(slot => photos.some(p => p.slot === slot.id));
  return <View>
    {!!question.instructions && <Instructions text={question.instructions} />}
    {(question.slots ?? []).map(slot => {
      const photo = photos.find(p => p.slot === slot.id);
      return <View key={slot.id} className="mt-3">
        {(question.slots ?? []).length > 1 && <Text className="mb-2 font-semi text-[15px] text-ink">{slot.label}</Text>}
        <Pressable accessibilityRole="button" accessibilityLabel={photo ? `${slot.label}: foto vervangen` : `${slot.label}: foto kiezen`} disabled={disabled || !!busy}
          onPress={() => void upload(slot.id)}
          className={`min-h-[64px] flex-row items-center gap-3 rounded-[14px] p-3 ${photo ? 'border border-ink-15 bg-white' : 'border border-dashed border-mint-700 bg-mint-50'}`}>
          {busy === slot.id ? <ActivityIndicator color="#108A82" /> : photo ? <PhotoImage url={photo.url} /> : <Camera size={22} color="#0E6F69" />}
          <Text className={`flex-1 font-semi text-[14px] ${photo ? 'text-ink' : 'text-mint-800'}`}>
            {busy === slot.id ? 'Bezig met uploaden…' : photo ? 'Foto toegevoegd · tik om te vervangen' : 'Foto maken of kiezen'}</Text>
        </Pressable>
      </View>;
    })}
    {!!question.caption && complaintPhoto && <View className="mt-4">
      <Text className="font-semi text-[13px] text-ink">{question.caption.label}</Text>
      <KeyboardTextInput accessibilityLabel={question.caption.label} placeholder={question.caption.placeholder} maxLength={500} editable={!disabled}
        value={caption} onChangeText={onCaption} className="mt-2 rounded-[14px] border border-ink-15 bg-canvas p-3 font-sans text-[15px] text-ink" />
    </View>}
    {!!error && <Text accessibilityRole="alert" className="mt-3 font-semi text-[13px] text-danger">{error}</Text>}
  </View>;
}
