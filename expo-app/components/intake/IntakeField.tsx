import { PhotoInstructions } from './PhotoInstructions';
// Field renderer for the protocol intake. Dispatches on `field.type` and
// reads/writes the value through the IntakeProvider. Sticking to one parent
// component keeps auto-save behavior uniform across every input type.

import { View, Text, Pressable } from 'react-native';
import { Check, Plus, Trash2 } from 'lucide-react-native';

import { IntakeInputFrame, IntakeTextInput as TextInput } from './IntakeScrollView';
import { Field, FieldValue, RepeaterSub, RepeaterRow } from '@/lib/intake/schema';
import { formatDate } from '@/lib/intake/dates';
import type { DateAnswer } from '@/lib/intake/dates';
import { createRepeaterRow, withRepeaterRowIds, isRepeaterNumberInput, repeaterNumberText, repeaterUnitColumns, repeaterUnitMissing, repeaterValueText } from '@/lib/intake/repeater';
import { MonthYearField } from './MonthYearField';
import { normalizeAnswer, isFieldRequired, isNoneOption, repeaterNotApplicable, repeaterNaKey, photoNotApplicable, photoReferences, photoSlotReferences } from '@/lib/intake/logic';
import { useIntake } from '@/lib/intake/store';
import { AttachmentField } from './AttachmentField';
import { ConfiguredPhotoField, PhotoExample } from './ConfiguredPhotoField';
import { FieldLabel } from './FieldLabel';
import { AgeField } from './AgeField';

/** Normalize a persisted value to an array — guards against stale answers
 * saved under a different field type (e.g. a radio value left behind when the
 * field became a multi), which previously crashed the renderer on toggle. */
function asArray<T = string>(value: FieldValue): T[] {
  if (Array.isArray(value)) return value as T[];
  if (value == null || value === '') return [];
  return [value as unknown as T];
}

/** Normalize a persisted value to a string for text-like inputs. */
function asText(value: FieldValue): string | undefined {
  if (value == null) return undefined;
  if (typeof value === 'string') return value;
  if (typeof value === 'number') return String(value);
  return undefined;
}

type Props = {
  field: Field;
  /** Section id used to scope the answer mutation. */
  sectionId: string;
  /** Auto-numbered position used for the eyebrow ("01", "02", …). */
  n: number;
  /** Backend-configured mutually exclusive none/not-applicable answers. */
  noneOptions: readonly string[];
};

export function IntakeField({ field, sectionId, n, noneOptions }: Props) {
  const { state, setField } = useIntake();
  const answerSection = field.answerSection ?? sectionId;
  const value = normalizeAnswer(field, state.answers[answerSection]?.[field.id]);
  const repeaterNa = repeaterNotApplicable(field, state.answers, sectionId);
  const set = (next: FieldValue) => {
    setField(answerSection, field.id, next);
  };
  const photoDesign = sectionId === 'intake-fotos' && field.type === 'photo';
  const slots = field.photoConfig?.slots ?? [];
  const photoCount = slots.length
    ? slots.reduce((count, slot) => count + photoSlotReferences(field, slot, value, state.answers, sectionId).length, 0)
    : photoReferences(value).length;
  const photoLimit = slots.length || field.photoConfig?.max;

  if (field.type === 'sectionhead') {
    return (
      <View className="mt-3 mb-2 border-t border-ink-8 pt-3">
        <Text className={field.photoConfig ? "font-bold text-[18px] leading-[24px] text-ink" : "font-semi uppercase text-teal-600 text-[11px] tracking-eyebrow"}>
          {field.label}
        </Text>
        {field.hint && <Text className={field.photoConfig ? "mt-2 text-[16px] leading-[23px] text-ink-70" : "mt-2 text-[13.5px] leading-[20px] text-ink-70"}>{field.hint}</Text>}
        <PhotoInstructions field={field} />
        <PhotoExample field={field} />

      </View>
    );
  }

  return (
    <View className={photoDesign ? '' : 'mb-5'}>
      {photoDesign && <View className="mb-3 flex-row items-center justify-between gap-2">
        <Text className="font-bold text-[11px] tracking-eyebrow text-teal-600">FOTO {String(n).padStart(2, '0')}</Text>
        <View className="rounded-full bg-canvas-2 px-3 py-1">
          <Text className="text-[11px] text-ink-70">{photoNotApplicable(field, state.answers, sectionId) ? 'Niet van toepassing' : `${photoCount}${photoLimit ? ` / ${photoLimit}` : ''} foto’s`}</Text>
        </View>
      </View>}
      <FieldLabel
        n={photoDesign ? 0 : n}
        label={field.label}
        hint={field.hint}
        photo={field.type === 'photo'}
        required={!photoDesign && isFieldRequired(field) && !field.photoConfig?.grouped_hooves}
        link={field.link}
      />
      {field.type === 'photo' && !field.photoConfig?.grouped_hooves && !photoDesign && <PhotoInstructions field={field} />}
      {field.type === 'repeater' && !!field.options?.length && !state.submittedAt && (
        <Pressable
          accessibilityRole="checkbox"
          accessibilityState={{ checked: repeaterNa }}
          onPress={() => setField(answerSection, repeaterNaKey(field), repeaterNa ? 'no' : 'yes')}
          className="mb-3 flex-row items-center gap-3 rounded-xl border border-ink-8 bg-white px-4 py-3"
        >
          <View className={`h-5 w-5 items-center justify-center rounded border ${repeaterNa ? 'border-mint-500 bg-mint-500' : 'border-ink-15 bg-white'}`}>
            {repeaterNa && <Check size={15} color="white" />}
          </View>
          <Text className="font-semi text-[14px] text-ink">{field.options?.[0]}</Text>
        </Pressable>
      )}
      {state.submittedAt && !['photo', 'file'].includes(field.type)
        ? repeaterNa ? <Text className="rounded-xl bg-white p-3 text-[16px] text-ink">{field.options?.[0]}</Text>
          : <ReadOnlyAnswer field={field} value={value} answers={state.answers[answerSection] ?? {}} />
        : repeaterNa ? null : renderInput(field, value, set, noneOptions, answerSection, photoDesign)}
    </View>
  );
}


function ReadOnlyAnswer({ field, value, answers }: { field: Field; value: FieldValue; answers: Record<string, FieldValue> }) {
  let text = '';
  if (field.type === 'repeater' && Array.isArray(value)) {
    const unitColumns = repeaterUnitColumns(field.sub ?? []);
    text = value.map(row => (field.sub ?? []).filter(sub => !unitColumns.has(sub.id)).map(sub => {
      const entry = row && typeof row === 'object' ? (row as RepeaterRow)[sub.id] : null;
      return entry ? `${sub.label}: ${sub.type === 'month_year' ? formatDate(entry) : repeaterValueText(row as RepeaterRow, sub)}` : '';
    }).filter(Boolean).join('\n')).filter(Boolean).join('\n\n');
  } else text = field.type === 'month_year' ? formatDate(value) : Array.isArray(value) ? value.join(' · ') : value == null ? '' : String(value);
  if (field.unit && text) text += ` ${field.unit}`;
  const birthDate = field.ageConfig && answers[field.ageConfig.date_field];
  if (birthDate) text += `${text ? '\n' : ''}${field.ageConfig!.date_label}: ${birthDate}`;
  return <Text selectable className="rounded-xl bg-white p-3 text-[16px] leading-[23px] text-ink">{text || 'Niet ingevuld'}</Text>;
}

function renderInput(
  field: Field,
  value: FieldValue,
  set: (v: FieldValue) => void,
  noneOptions: readonly string[],
  sectionId: string,
  photoDesign = false,
) {
  switch (field.type) {
    case 'text':
      if (field.lines && field.lines > 1) {
        return (
          <MultiLineTextField
            value={asArray(value)}
            onChange={set}
            lines={field.lines}
            placeholder={field.placeholder}
          />
        );
      }
      return (
        <TextInputField
          value={asText(value)}
          onChange={set}
          unit={field.unit}
          placeholder={field.placeholder}
        />
      );
    case 'textarea':
      return (
        <TextAreaField
          value={asText(value)}
          onChange={set}
          tall={field.tall}
          lines={field.lines}
          placeholder={field.placeholder}
        />
      );
    case 'number':
      if (field.ageConfig) return <AgeField field={field} sectionId={sectionId} />;
      return (
        <View>
          <TextInputField
            value={field.options?.includes(String(value)) ? undefined : asText(value)}
            onChange={(v) => set(v === '' ? undefined : Number(v))}
            unit={field.unit}
            placeholder={field.placeholder}
            keyboard="decimal-pad"
          />
          {(field.options ?? []).map(option => (
            <Pressable key={option} accessibilityRole="radio" accessibilityState={{ selected: value === option }}
              onPress={() => set(value === option ? undefined : option)} className="mt-2 flex-row items-center gap-2 py-2">
              <View className={`h-5 w-5 rounded-full border-2 ${value === option ? 'border-mint-500 bg-mint-500' : 'border-ink-15'}`} />
              <Text className="text-[14px] text-ink">{option}</Text>
            </Pressable>
          ))}
        </View>
      );
    case 'date':
      return (
        <TextInputField
          value={asText(value)}
          onChange={set}
          placeholder={field.placeholder ?? 'dd-mm-jjjj'}
        />
      );
    case 'month_year':
      return <MonthYearField value={value} onChange={set} config={field.dateConfig} label={field.label} />;
    case 'radio':
      return (
        <RadioField
          options={field.options ?? []}
          value={asText(value)}
          onChange={set}
        />
      );
    case 'multi':
      return (
        <MultiField
          options={field.options ?? []}
          value={asArray(value)}
          onChange={set}
          noneOptions={noneOptions}
        />
      );
    case 'photo':
      return <ConfiguredPhotoField field={field} sectionId={sectionId} value={value} onChange={set} design={photoDesign} />;
    case 'file':
      return <AttachmentField value={asArray(value)} onChange={set} section={sectionId} field={field.id} photo={false} />;
    case 'repeater':
      return (
        <RepeaterField
          sub={field.sub ?? []}
          firstAddLabel={sectionId === 'voer' && ['huidig-extra', 'historie-extra'].includes(field.id) ? 'Supplement toevoegen' : undefined}
          addLabel={sectionId === 'medisch' && field.id === 'medicatie-ooit-details' ? 'Medicatie toevoegen' : undefined}
          value={asArray<RepeaterRow>(value)}
          onChange={(rows) => set(rows)}
        />
      );
    default:
      return null;
  }
}

/* ---------------------------------------------------------------- TEXT/NUM */

function TextInputField({
  value,
  onChange,
  unit,
  placeholder,
  keyboard,
}: {
  value?: string;
  onChange: (v: string) => void;
  unit?: string;
  placeholder?: string;
  keyboard?: 'default' | 'decimal-pad';
}) {
  return (
    <IntakeInputFrame className="flex-row items-center rounded-xl border border-ink-8 bg-white">
      <TextInput
        value={value ?? ''}
        onChangeText={onChange}
        placeholder={placeholder}
        placeholderTextColor="rgba(27,42,42,0.55)"
        keyboardType={keyboard === 'decimal-pad' ? 'decimal-pad' : 'default'}
        className="flex-1 px-4 py-3.5 font-sans text-[16px] text-ink"
        style={keyboard === 'decimal-pad' ? { fontWeight: '600' } : undefined}
      />
      {unit && (
        <Text className="pr-4 font-semi text-[13px] text-ink-70">{unit}</Text>
      )}
    </IntakeInputFrame>
  );
}

/** N stacked single-line inputs whose values are stored as a string array. */
function MultiLineTextField({
  value,
  onChange,
  lines,
  placeholder,
}: {
  value: string[];
  onChange: (v: string[]) => void;
  lines: number;
  placeholder?: string;
}) {
  const update = (i: number, v: string) => {
    const next = Array.from({ length: lines }, (_, idx) => value[idx] ?? '');
    next[i] = v;
    onChange(next);
  };
  return (
    <View className="gap-2">
      {Array.from({ length: lines }).map((_, i) => (
        <IntakeInputFrame key={i} className="flex-row items-center rounded-xl border border-ink-8 bg-white">
          <TextInput
            value={value[i] ?? ''}
            onChangeText={(v) => update(i, v)}
            placeholder={placeholder}
            placeholderTextColor="rgba(27,42,42,0.55)"
            className="flex-1 px-4 py-3.5 font-sans text-[16px] text-ink"
          />
        </IntakeInputFrame>
      ))}
    </View>
  );
}

function TextAreaField({
  value,
  onChange,
  tall,
  lines,
  placeholder,
}: {
  value?: string;
  onChange: (v: string) => void;
  tall?: boolean;
  lines?: number;
  placeholder?: string;
}) {
  return (
    <IntakeInputFrame className="rounded-xl border border-ink-8 bg-white"><TextInput
      multiline
      numberOfLines={lines ?? (tall ? 12 : 4)}
      value={value ?? ''}
      onChangeText={onChange}
      placeholder={placeholder}
      placeholderTextColor="rgba(27,42,42,0.55)"
      className="px-4 py-3.5 font-sans text-[16px] text-ink"
      style={{ minHeight: (lines ? lines * 24 + 28 : tall ? 288 : 96) - 2, ...(lines ? { lineHeight: 24 } : {}), textAlignVertical: 'top' }}
    /></IntakeInputFrame>
  );
}

/* ---------------------------------------------------------------- RADIO */

/** Options that are only whole numbers counting up by one, such as 0 to 10 (the hint explains the scale). */
export function isNumberScale(options: string[]) {
  return options.length >= 5 && options.length <= 11 && options.every((o, i) => /^\d{1,2}$/.test(o) && Number(o) === Number(options[0]) + i);
}

function RadioField({
  options,
  value,
  onChange,
}: {
  options: string[];
  value?: string;
  onChange: (v: string) => void;
}) {
  // A scale such as 0–10 (only short numbers) → one row of square buttons, the same as in the health evaluation.
  if (isNumberScale(options)) {
    return (
      <View>
        <View className="flex-row gap-1">
          {options.map((o) => {
            const active = value === o;
            return (
              <Pressable
                key={o}
                accessibilityRole="radio"
                accessibilityState={{ selected: active }}
                onPress={() => onChange(o)}
                className={`aspect-square flex-1 items-center justify-center rounded-[10px] border ${active ? 'border-mint-500 bg-mint-50' : 'border-ink-8 bg-white'}`}
              >
                <Text className={`font-semi text-[13px] ${active ? 'text-teal-600' : 'text-ink-70'}`}>{o}</Text>
              </Pressable>
            );
          })}
        </View>
      </View>
    );
  }
  // ≤4 short labels → horizontal pill row; otherwise stacked rows for legibility.
  const compact = options.length <= 4 && options.every((o) => o.length <= 12);
  if (compact) {
    return (
      <View className="flex-row gap-1.5">
        {options.map((o) => {
          const active = value === o;
          return (
            <Pressable
              key={o}
              onPress={() => onChange(o)}
              className={`flex-1 items-center justify-center rounded-xl border py-3 ${
                active
                  ? 'border-mint-500 bg-mint-50'
                  : 'border-ink-8 bg-white'
              }`}
            >
              <Text
                className={`text-center font-semi text-[13px] ${
                  active ? 'text-teal-600' : 'text-ink-70'
                }`}
              >
                {o}
              </Text>
            </Pressable>
          );
        })}
      </View>
    );
  }
  return (
    <View className="gap-2">
      {options.map((o) => {
        const active = value === o;
        return (
          <Pressable
            key={o}
            onPress={() => onChange(o)}
            className={`flex-row items-center gap-3 rounded-xl border px-4 py-3 ${
              active ? 'border-mint-500 bg-mint-50' : 'border-ink-8 bg-white'
            }`}
          >
            <View
              className={`h-5 w-5 items-center justify-center rounded-full border-2 ${
                active ? 'border-mint-500 bg-mint-500' : 'border-ink-15 bg-white'
              }`}
            >
              {active && <View className="h-2 w-2 rounded-full bg-white" />}
            </View>
            <Text
              className={`flex-1 font-semi text-[14px] ${
                active ? 'text-teal-600' : 'text-ink'
              }`}
            >
              {o}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

/* ---------------------------------------------------------------- MULTI */

function MultiField({
  options,
  value,
  onChange,
  noneOptions,
}: {
  options: string[];
  value: string[];
  onChange: (v: string[]) => void;
  noneOptions: readonly string[];
}) {
  const toggle = (o: string) => {
    // Mutually exclusive "none" sentinel ("geen", "Geen van onderstaande",
    // "Nee, nooit", …) — picking it clears everything else; picking any other
    // option clears a previously selected sentinel. Mirrors how the therapist
    // reads the answers.
    if (isNoneOption(o, noneOptions)) {
      onChange(value.includes(o) ? [] : [o]);
      return;
    }
    const filtered = value.filter((v) => !isNoneOption(v, noneOptions));
    onChange(
      filtered.includes(o) ? filtered.filter((v) => v !== o) : [...filtered, o],
    );
  };
  // Short labels → wrap chips; long labels → checkbox rows for readability.
  const useChips = options.every((o) => o.length <= 14);
  if (useChips) {
    return (
      <View className="flex-row flex-wrap gap-1.5">
        {options.map((o) => {
          const active = value.includes(o);
          return (
            <Pressable
              key={o}
              onPress={() => toggle(o)}
              className={`flex-row items-center rounded-pill border px-3.5 py-2 ${
                active
                  ? 'border-mint-500 bg-mint-500'
                  : 'border-ink-8 bg-white'
              }`}
            >
              {active && (
                <Check size={12} color="#fff" strokeWidth={3} style={{ marginRight: 4 }} />
              )}
              <Text
                className={`font-semi text-[13px] ${active ? 'text-white' : 'text-ink-70'}`}
              >
                {o}
              </Text>
            </Pressable>
          );
        })}
      </View>
    );
  }
  return (
    <View className="gap-2">
      {options.map((o) => {
        const active = value.includes(o);
        return (
          <Pressable
            key={o}
            onPress={() => toggle(o)}
            className={`flex-row items-center gap-3 rounded-xl border px-4 py-3 ${
              active ? 'border-mint-500 bg-mint-50' : 'border-ink-8 bg-white'
            }`}
          >
            <View
              className={`h-5 w-5 items-center justify-center rounded-md border-2 ${
                active ? 'border-mint-500 bg-mint-500' : 'border-ink-15 bg-white'
              }`}
            >
              {active && <Check size={14} color="#fff" strokeWidth={3} />}
            </View>
            <Text
              className={`flex-1 font-semi text-[14px] ${
                active ? 'text-teal-600' : 'text-ink'
              }`}
            >
              {o}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

/* ---------------------------------------------------------------- PHOTO */

function RepeaterField({
  firstAddLabel,
  addLabel,
  sub,
  value,
  onChange,
}: {
  firstAddLabel?: string;
  addLabel?: string;
  sub: RepeaterSub[];
  value: RepeaterRow[];
  onChange: (rows: RepeaterRow[]) => void;
}) {
  const rows = withRepeaterRowIds(value);
  const add = () => onChange([...rows, createRepeaterRow()]);
  const remove = (id: string) => onChange(rows.filter(row => row._rowId !== id));
  const update = (id: string, key: string, v: string | DateAnswer | undefined) => {
    const next = [...rows];
    const i = next.findIndex(row => row._rowId === id);
    if (i < 0) return;
    next[i] = { ...(next[i] ?? {}) };
    if (v === undefined) delete next[i][key]; else next[i][key] = v;
    onChange(next);
  };

  return (
    <View>
      <View className="gap-3">
        {rows.map((row, i) => (
          <View
            key={row._rowId as string}
            className="gap-5 rounded-xl border border-ink-8 bg-white p-4"
          >
            <View className="flex-row items-center justify-between">
              <Text className="font-semi text-[13px] leading-[20px] text-ink-70">
                #{i + 1}
              </Text>
              <Pressable accessibilityRole="button" accessibilityLabel={`Verwijder item ${i + 1}`} onPress={() => remove(row._rowId as string)} hitSlop={8} className="h-11 w-11 items-center justify-center">
                <Trash2 size={20} color="rgba(27,42,42,0.7)" />
              </Pressable>
            </View>
            {sub.map((s) => (
              <View key={s.id}>
                <Text className="mb-2 text-[14.5px] leading-[20px] font-semi text-ink">
                  {s.label}
                </Text>
                {s.hint && (
                  <Text className="mb-2 text-[12px] leading-[16px] text-ink-70">{s.hint}</Text>
                )}
                {s.type === 'month_year' ? <MonthYearField value={row[s.id]} onChange={v => update(row._rowId as string, s.id, v)} config={s.dateConfig} label={`${s.label} #${i + 1}`} /> : s.type === 'radio' && s.options ? (
                  <View className="flex-row flex-wrap gap-2">
                    {s.options.map((o) => {
                      const active = row[s.id] === o;
                      return (
                        <Pressable
                          key={o}
                          onPress={() => update(row._rowId as string, s.id, o)}
                          className={`min-h-12 items-center justify-center rounded-pill border px-4 py-3 ${
                            active ? 'border-mint-500 bg-mint-500' : 'border-ink-8 bg-canvas'
                          }`}
                        >
                          <Text
                            className={`font-semi text-[15px] leading-[22px] ${
                              active ? 'text-white' : 'text-ink-70'
                            }`}
                          >
                            {o}
                          </Text>
                        </Pressable>
                      );
                    })}
                  </View>
                ) : (
                  <View>
                  <IntakeInputFrame radius={8} className="flex-row items-center rounded-lg border border-ink-8 bg-canvas"><TextInput
                    accessibilityLabel={`${s.label} #${i + 1}`}
                    value={s.type === 'number' ? repeaterNumberText(row[s.id], s.unit) : typeof row[s.id] === 'string' ? row[s.id] as string : ''}
                    onChangeText={(v) => { if (s.type !== 'number' || isRepeaterNumberInput(v)) update(row._rowId as string, s.id, v); }}
                    multiline={s.type === 'textarea'}
                    keyboardType={s.type === 'number' ? 'decimal-pad' : 'default'}
                    placeholderTextColor="rgba(27,42,42,0.55)"
                    className="min-w-0 flex-1 px-4 py-3.5 font-sans text-[16px] leading-[22px] text-ink"
                    style={s.type === 'textarea' ? { minHeight: 112, textAlignVertical: 'top' } : { minHeight: 48 }}
                  />{s.unit && <Text className="pr-4 font-semi text-[15px] text-ink-70">{s.unit}</Text>}</IntakeInputFrame>
                  {s.type === 'number' && !!row[s.id] && !repeaterNumberText(row[s.id], s.unit) && <Text className="mt-2 text-[13px] leading-[20px] text-ink-70">Eerder ingevuld: {String(row[s.id])}. Vul hierboven alleen het getal{s.unit ? ` in ${s.unit}` : ''} in.</Text>}
                  {repeaterUnitMissing(row as RepeaterRow, s) && <Text className="mt-2 text-[13px] leading-[20px] text-ink-70">Kies hieronder de eenheid.</Text>}
                  </View>
                )}
              </View>
            ))}
          </View>
        ))}
      </View>
      <Pressable
        onPress={add}
        className="mt-3 min-h-12 flex-row items-center justify-center gap-2 rounded-xl border border-dashed border-ink-15 bg-white px-4 py-3.5"
      >
        <Plus size={20} color="#108A82" />
        <Text className="font-semi text-[15px] leading-[22px] text-teal-600">
          {addLabel ?? (value.length === 0 ? (firstAddLabel ?? 'Eerste toevoegen') : 'Nog één toevoegen')}
        </Text>
      </Pressable>
    </View>
  );
}
