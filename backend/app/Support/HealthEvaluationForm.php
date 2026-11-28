<?php

namespace App\Support;

use App\Models\Protocol;
use Illuminate\Validation\ValidationException;

/**
 * The structured health evaluation (schema version 2). The form is built per protocol from the horse's intake: the
 * main complaint and, when given, the second complaint each get their own block. The whole definition is stored with
 * the first save, so later changes to this class never change the questions of an evaluation already started.
 *
 * Question types: choice (one option), multi (several options; "details" asks a short text per chosen option),
 * text, scale (0-10), matrix (one option per row), note (text only). A question or step with "showIf" is shown only
 * when that answer is (or is not) one of the listed values. Hidden answers are dropped when saving.
 */
class HealthEvaluationForm
{
    public const VERSION = 2;

    public const COMPLAINT_WORSE = ['Onveranderd', 'Enigszins verergerd', 'Sterk verergerd'];

    public const GENERAL_WORSE = ['Enigszins verslechterd', 'Sterk verslechterd'];

    /** The photo slots: the four views are required, the complaint photo is optional. */
    public const PHOTO_SLOTS = ['links' => 'Hele paard van links', 'rechts' => 'Hele paard van rechts', 'voor' => 'Vooraanzicht', 'achter' => 'Achteraanzicht', 'klacht' => 'Foto van de klacht'];

    private const ACUTE_FALLBACK = ['Koorts / verhoging', 'Koliek(achtige) klachten', 'Acute kreupelheid', 'Ernstige benauwdheid / ademhalingsproblemen',
        'Ernstige wond of recent trauma', 'Acute neurologische verschijnselen', 'Herstel van operatie, blessure of ziekte', 'Pijnstillers / ontstekingsremmers',
        'Antibiotica', 'Geen van bovenstaande'];

    /** The complaints from the intake that the evaluation asks about, with the severity given at the start if any. */
    public function complaints(Protocol $protocol): array
    {
        $answers = [];
        $intake = $protocol->intake;
        if ($intake) {
            foreach ($intake->answers()->where('section_id', 'klacht')->get(['field_id', 'value']) as $answer) {
                $answers[$answer->field_id] = json_decode($answer->value ?? 'null', true);
            }
        }
        $text = fn ($value) => is_string($value) ? trim($value) : '';
        $severity = fn ($value) => is_numeric($value) && (float) $value >= 0 && (float) $value <= 10 ? (int) round((float) $value) : null;
        $complaints = [['key' => 'main', 'label' => 'Belangrijkste klacht', 'short' => 'de belangrijkste klacht',
            'text' => $text($answers['hulpvraag'] ?? null), 'startSeverity' => $severity($answers['cijfer-ernst-klacht'] ?? null)]];
        $sub = $text($answers['subklacht'] ?? null);
        // Intakes from before the yes/no question only have the text; an explicit "Nee" hides an old text.
        if ($sub !== '' && ($answers['heeft-subklacht'] ?? 'Ja') !== 'Nee') {
            $complaints[] = ['key' => 'sub', 'label' => 'Tweede klacht', 'short' => 'de tweede klacht', 'text' => $sub,
                'startSeverity' => $severity($answers['cijfer-ernst-klacht2'] ?? null)];
        }

        return $complaints;
    }

    /** The acute options of the intake, so both forms ask the same. */
    private function acuteOptions(): array
    {
        $options = \App\Models\IntakeField::where('key', 'acuut')->where('active', true)
            ->whereHas('section', fn ($q) => $q->where('key', 'klacht'))->value('options');
        $options = is_string($options) ? json_decode($options, true) : $options;

        return is_array($options) && $options ? array_values(array_filter($options, 'is_string')) : self::ACUTE_FALLBACK;
    }

    public function definition(Protocol $protocol): array
    {
        $horse = $protocol->horse->name;
        $complaints = $this->complaints($protocol);
        $acute = $this->acuteOptions();
        $acuteNone = collect($acute)->first(fn ($o) => str_starts_with(mb_strtolower($o), 'geen')) ?? 'Geen van bovenstaande';
        $present = ['Ja', 'Nee', 'Af en toe', 'Moeilijk te beoordelen'];
        $freq = ['Continu', 'Dagelijks', 'Meerdere keren per week', 'Ongeveer één keer per week', 'Enkele keren per maand', 'Eenmalig', 'Niet waargenomen', 'Geen duidelijk patroon', 'Moeilijk te beoordelen'];
        $impact = ['Niet', 'Nauwelijks', 'Enigszins', 'In sterke mate', 'In zeer sterke mate', 'Moeilijk te beoordelen'];
        $ynk = ['Ja', 'Nee', 'Weet ik niet'];
        $severityHint = '0 betekent dat de klacht afwezig is, 10 dat de klacht zeer ernstig aanwezig is.';

        $steps = [['id' => 'intro', 'kind' => 'intro', 'title' => 'Welkom']];
        $steps[] = ['id' => 'general', 'title' => 'Algemene gezondheid', 'eyebrow' => 'Stap 1', 'heading' => 'Algemene gezondheid en welzijn',
            'lead' => "Vergelijk steeds met hoe {$horse} was bij de start van het traject.", 'questions' => [
                ['id' => 'general', 'type' => 'choice', 'label' => "Hoe beoordeel je de algemene gezondheid en het welzijn van {$horse} ten opzichte van de start van het traject?",
                    'options' => ['Sterk verbeterd', 'Enigszins verbeterd', 'Onveranderd', 'Enigszins verslechterd', 'Sterk verslechterd', 'Wisselend', 'Moeilijk te beoordelen']],
                ['id' => 'general_why', 'type' => 'text', 'label' => 'Waar baseer je jouw beoordeling op?'],
                ['id' => 'parts', 'type' => 'matrix', 'label' => 'Hoe beoordeel je onderstaande onderdelen ten opzichte van de start van het traject?',
                    'options' => ['Verbeterd', 'Onveranderd', 'Verslechterd', 'Wisselend', 'Niet te beoordelen'],
                    'rows' => collect(['energy' => 'Energie en vitaliteit', 'comfort' => 'Lichamelijk comfort', 'mobility' => 'Bewegingsvrijheid en soepelheid',
                        'capacity' => 'Fysieke belastbaarheid', 'mood' => 'Gemoedstoestand', 'stress' => 'Omgang met stress en prikkels',
                        'social' => 'Sociaal gedrag', 'rest' => 'Rust- en slaapgedrag'])->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values()->all()],
                ['id' => 'new_complaint', 'type' => 'choice', 'label' => 'Zijn er sinds de start van het traject nieuwe klachten, gedragingen of lichamelijke bijzonderheden opgemerkt?',
                    'options' => ['Ja', 'Nee', 'Weet ik niet zeker']],
                ['id' => 'new_complaint_note', 'type' => 'note', 'label' => 'Later in de evaluatie vragen we je deze nieuwe klacht kort te beschrijven.',
                    'showIf' => ['id' => 'new_complaint', 'in' => ['Ja']]],
            ]];
        foreach ($complaints as $index => $complaint) {
            $k = $complaint['key'];
            $presentNow = ['id' => "{$k}_present", 'notIn' => ['Nee']];
            $steps[] = ['id' => "complaint_{$k}", 'title' => $complaint['label'], 'eyebrow' => 'Stap 2 · klacht '.($index + 1).' van '.count($complaints),
                'heading' => 'De klachten: toen en nu', 'complaint' => $k, 'questions' => [
                    ['id' => "{$k}_present", 'type' => 'choice', 'label' => 'Is deze klacht op dit moment nog aanwezig?', 'options' => $present],
                    ['id' => "{$k}_freq", 'type' => 'choice', 'follow' => true, 'label' => 'Hoe vaak heb je deze klacht de afgelopen vier weken waargenomen?', 'options' => $freq,
                        'showIf' => $presentNow + ['answered' => true]],
                    ['id' => "{$k}_severity", 'type' => 'scale', 'label' => 'Hoe ernstig is de klacht wanneer deze aanwezig is?', 'hint' => $severityHint, 'showIf' => $presentNow],
                    ['id' => "{$k}_impact", 'type' => 'choice', 'label' => "In welke mate beïnvloedt deze klacht het dagelijks functioneren van {$horse}?", 'options' => $impact, 'showIf' => $presentNow],
                    ['id' => "{$k}_vs_start", 'type' => 'choice', 'label' => 'Hoe beoordeel je de klacht ten opzichte van de start van het traject?',
                        'options' => ['Volledig verdwenen', 'Sterk verminderd', 'Enigszins verminderd', 'Onveranderd', 'Enigszins verergerd', 'Sterk verergerd', 'Moeilijk te beoordelen']],
                    ['id' => "{$k}_course", 'type' => 'choice', 'label' => 'Hoe is het verloop van de klacht gedurende de afgelopen drie maanden geweest?',
                        'options' => ['Geleidelijk verminderd', 'Geleidelijk verergerd', 'Vrijwel constant gebleven', 'Afwisselend beter en slechter', 'Tijdelijk verdwenen en teruggekeerd',
                            'Verdwenen en niet meer teruggekeerd', 'Geen duidelijk verloop herkenbaar', 'Moeilijk te beoordelen']],
                    ['id' => "{$k}_moments", 'type' => 'choice', 'label' => 'Zijn er specifieke momenten, situaties of omstandigheden waarin de klacht meer of minder aanwezig is?', 'options' => $ynk],
                    ['id' => "{$k}_moments_text", 'type' => 'text', 'follow' => true, 'label' => 'Wanneer is de klacht meer of juist minder aanwezig?', 'showIf' => ['id' => "{$k}_moments", 'in' => ['Ja']]],
                    ['id' => "{$k}_extra", 'type' => 'text', 'optional' => true, 'label' => 'Zijn er nog bijzonderheden over deze klacht die je wilt toelichten?'],
                ]];
        }
        $steps[] = ['id' => 'new', 'title' => 'Nieuwe klacht', 'eyebrow' => 'Stap 2 · nieuwe klacht', 'heading' => 'Wat is er nieuw?',
            'lead' => 'Je gaf aan dat er sinds de start iets nieuws is opgemerkt. Vertel er kort meer over.', 'showIf' => ['id' => 'new_complaint', 'in' => ['Ja']], 'questions' => [
                ['id' => 'new_description', 'type' => 'text', 'label' => 'Wat heb je opgemerkt?', 'placeholder' => 'Beschrijf zo concreet mogelijk wat je ziet of merkt'],
                ['id' => 'new_since', 'type' => 'choice', 'label' => 'Sinds wanneer?', 'options' => ['Minder dan 2 weken', '2 tot 6 weken', 'Langer dan 6 weken', 'Weet ik niet']],
                ['id' => 'new_freq', 'type' => 'choice', 'label' => 'Hoe vaak heb je dit de afgelopen vier weken waargenomen?', 'options' => $freq],
                ['id' => 'new_severity', 'type' => 'scale', 'label' => 'Hoe ernstig is het wanneer het aanwezig is?', 'hint' => $severityHint],
                ['id' => 'new_impact', 'type' => 'choice', 'label' => "In welke mate beïnvloedt dit het dagelijks functioneren van {$horse}?", 'options' => $impact],
                ['id' => 'new_moments', 'type' => 'choice', 'label' => 'Zijn er momenten of situaties waarin het meer of minder aanwezig is?', 'options' => $ynk],
                ['id' => 'new_moments_text', 'type' => 'text', 'follow' => true, 'label' => 'Wanneer is het meer of juist minder aanwezig?', 'showIf' => ['id' => 'new_moments', 'in' => ['Ja']]],
                ['id' => 'new_extra', 'type' => 'text', 'optional' => true, 'label' => 'Wil je hier nog iets over toelichten?'],
            ]];
        $steps[] = ['id' => 'priority', 'title' => 'Prioriteit', 'eyebrow' => 'Stap 2 · tot slot', 'heading' => 'Wat is nu het belangrijkst?', 'questions' => [
            ['id' => 'priority', 'type' => 'text', 'label' => 'Welke klachten of aandachtspunten hebben voor jou op dit moment de meeste prioriteit?'],
        ]];
        $comply = ['Volledig', 'Grotendeels', 'Gedeeltelijk', 'Nauwelijks'];
        $steps[] = ['id' => 'months', 'title' => 'Afgelopen maanden', 'eyebrow' => 'Stap 3', 'heading' => 'Hoe gingen de afgelopen maanden?',
            'lead' => "Jouw ervaringen helpen ons om de ontwikkeling van {$horse} beter te begrijpen en het vervolgadvies af te stemmen op wat {$horse} nodig heeft en wat voor jou haalbaar is.", 'questions' => [
                ['id' => 'comply_herbs', 'type' => 'choice', 'label' => 'In hoeverre is het gelukt om de kruiden en producten uit het herstelplan volgens advies te geven?', 'options' => $comply],
                ['id' => 'comply_nutrition', 'type' => 'choice', 'label' => 'In hoeverre is het gelukt om de adviezen onder het kopje "Voeding" toe te passen?', 'options' => $comply],
                ['id' => 'comply_care', 'type' => 'choice', 'label' => 'In hoeverre is het gelukt om de adviezen onder het kopje "Zorg" toe te passen?', 'options' => $comply],
                ['id' => 'herb_notes', 'type' => 'choice', 'label' => 'Heb je bijzonderheden opgemerkt bij het geven van de kruiden of producten?', 'options' => ['Ja', 'Nee', 'Weet ik niet zeker']],
                ['id' => 'herb_notes_text', 'type' => 'text', 'follow' => true, 'label' => 'Licht kort toe', 'showIf' => ['id' => 'herb_notes', 'in' => ['Ja', 'Weet ik niet zeker']]],
            ]];
        $steps[] = ['id' => 'changes', 'title' => 'Veranderingen', 'eyebrow' => 'Stap 4', 'heading' => 'Veranderingen in voeding, huisvesting en verzorging', 'questions' => [
            ['id' => 'changes', 'type' => 'multi', 'details' => true, 'none' => 'Geen van deze', 'hint' => 'Je kunt meerdere antwoorden selecteren.',
                'label' => 'Zijn er de afgelopen drie maanden veranderingen geweest in de leefomgeving, voeding, beweging of verzorging van je paard?',
                'options' => ['Andere huisvesting of weidegang', 'Ander hooi of voer', 'Training veranderd', 'Verandering in hoefverzorging of beslag', 'Verandering in dagelijkse routine',
                    'Stressvolle gebeurtenis', 'Ziekte of blessure', 'Nieuwe medicatie', 'Medicatie aangepast of gestopt', 'Vaccinatie of ontworming', 'Gebitsbehandeling gehad',
                    'Dierenarts geweest', 'Behandeling door een andere therapeut', 'Verandering in eigenaar, verzorger of ruiter', 'Overig', 'Geen van deze']],
            ['id' => 'acute', 'type' => 'multi', 'none' => $acuteNone, 'hint' => 'Je kunt meerdere antwoorden selecteren.', 'label' => 'Speelt er NU iets van het volgende?', 'options' => $acute],
            ['id' => 'acute_note', 'type' => 'note', 'tone' => 'alert', 'label' => 'Neem bij acute klachten altijd direct contact op met je dierenarts. Je therapeut krijgt ook een melding en kijkt met je mee.',
                'showIf' => ['id' => 'acute', 'notIn' => [$acuteNone], 'answered' => true]],
        ]];
        $slot = fn (string $id) => ['id' => $id, 'label' => self::PHOTO_SLOTS[$id]];
        $steps[] = ['id' => 'photos', 'title' => "Foto's", 'eyebrow' => 'Stap 5', 'heading' => "Foto's",
            'lead' => "Met foto's wordt de ontwikkeling van {$horse} zichtbaar.", 'questions' => [
                ['id' => 'photos_horse', 'type' => 'photos', 'label' => 'Actuele foto’s van je paard',
                    'hint' => 'Met deze foto’s krijg ik een beter beeld van onder andere lichaamsconditie, bespiering en houding.',
                    'instructions' => 'Zet je paard zo natuurlijk en recht mogelijk op een vlakke ondergrond. Zorg dat het hele paard, inclusief de hoeven, zichtbaar is. Fotografeer bij voorkeur bij goed daglicht en zonder deken, zadel of andere uitrusting die het lichaam bedekt. Houd de camera ongeveer ter hoogte van het midden van het lichaam en fotografeer zo recht mogelijk. Gebruik geen filters of andere beeldbewerking.',
                    'slots' => [$slot('links'), $slot('rechts'), $slot('voor'), $slot('achter')]],
                ['id' => 'photos_complaint', 'type' => 'photos', 'optional' => true, 'label' => 'Is je klacht zichtbaar?',
                    'hint' => 'Voeg alleen een foto toe als je klacht zichtbaar is. Een foto helpt om beter te begrijpen wat je bedoelt.',
                    'instructions' => 'Maak bij voorkeur eerst een overzichtsfoto waarop duidelijk is waar op het paard de klacht zich bevindt. Voeg indien nuttig daarnaast een foto van dichterbij toe waarop het betreffende gebied duidelijk zichtbaar is. Gebruik scherpe, onbewerkte foto’s bij goed licht.',
                    'slots' => [$slot('klacht')], 'caption' => ['label' => 'Eventuele toelichting', 'placeholder' => 'Plekje op de hals']],
            ]];
        $steps[] = ['id' => 'done', 'kind' => 'done', 'title' => 'Klaar'];

        return ['version' => self::VERSION, 'horseName' => $horse, 'complaints' => $complaints, 'steps' => $steps];
    }

    /** @return list<array> Every question of the definition, with its step. */
    public function questions(array $definition): array
    {
        $out = [];
        foreach ($definition['steps'] as $step) {
            foreach ($step['questions'] ?? [] as $question) {
                $out[] = $question + ['step' => $step];
            }
        }

        return $out;
    }

    public function visible(?array $condition, array $answers): bool
    {
        if (! $condition) {
            return true;
        }
        $value = $answers[$condition['id']] ?? null;
        $values = is_array($value) ? $value : ($value === null || $value === '' ? [] : [(string) $value]);
        if (($condition['answered'] ?? false) && ! $values) {
            return false;
        }
        if (isset($condition['in'])) {
            return (bool) array_intersect($values, $condition['in']);
        }
        if (isset($condition['notIn'])) {
            return ! array_intersect($values, $condition['notIn']) || array_diff($values, $condition['notIn']);
        }

        return true;
    }

    private function shown(array $question, array $answers): bool
    {
        return $this->visible($question['step']['showIf'] ?? null, $answers) && $this->visible($question['showIf'] ?? null, $answers);
    }

    /**
     * Keeps only answers to visible questions, checks their shape and, when submitting, that every visible question that
     * is not optional is answered. @throws ValidationException
     */
    public function clean(array $definition, array $answers, bool $submit, array $photoSlots = []): array
    {
        $errors = [];
        $clean = [];
        // Visibility depends on earlier answers only, so one pass in order is enough.
        foreach ($this->questions($definition) as $question) {
            $id = $question['id'];
            if ($question['type'] === 'note' || ! $this->shown($question, $clean)) {
                continue;
            }
            if ($question['type'] === 'photos') {
                // The photos themselves are uploaded separately; here only that the required ones are there.
                $missing = array_diff(array_column($question['slots'], 'id'), $photoSlots);
                if ($submit && ! ($question['optional'] ?? false) && $missing) {
                    $errors["answers.$id"] = 'Voeg alle vier de foto’s toe om je evaluatie te versturen.';
                }
                $caption = trim((string) ($answers[$id.'_caption'] ?? ''));
                if (isset($question['caption']) && $caption !== '') {
                    $clean[$id.'_caption'] = mb_substr($caption, 0, 500);
                }

                continue;
            }
            [$value, $error] = $this->value($question, $answers[$id] ?? null);
            if (! $error && $submit && $question['type'] === 'matrix' && $value !== null && ! $this->matrixComplete($question, $value)) {
                $error = 'Beantwoord elk onderdeel om verder te gaan.';
            }
            if ($error) {
                $errors["answers.$id"] = $error;

                continue;
            }
            if ($value === null) {
                if ($submit && ! ($question['optional'] ?? false)) {
                    $errors["answers.$id"] = 'Beantwoord deze vraag om verder te gaan.';
                }

                continue;
            }
            if ($question['type'] === 'multi' && ($question['details'] ?? false)) {
                $details = [];
                foreach ($value as $option) {
                    if ($option === ($question['none'] ?? null)) {
                        continue;
                    }
                    $text = trim((string) (($answers[$id.'_details'] ?? [])[$option] ?? ''));
                    if ($text !== '') {
                        $details[$option] = mb_substr($text, 0, 1000);
                    } elseif ($submit) {
                        $errors["answers.{$id}_details"] = 'Licht elke gekozen verandering kort toe.';
                    }
                }
                if ($details) {
                    $clean[$id.'_details'] = $details;
                }
            }
            $clean[$id] = $value;
        }
        // Re-check visibility with the cleaned answers only: a stale hidden answer must not unlock a question.
        foreach (array_keys($clean) as $id) {
            $question = collect($this->questions($definition))->firstWhere('id', preg_replace('/_details$/', '', $id));
            if ($question && ! $this->shown($question, $clean)) {
                unset($clean[$id], $clean[$id.'_details']);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /** @return array{0: mixed, 1: ?string} The cleaned value (null when unanswered) and an error. */
    private function value(array $question, mixed $value): array
    {
        $invalid = [null, 'Dit antwoord is niet geldig. Kies een van de getoonde antwoorden.'];
        switch ($question['type']) {
            case 'choice':
                if ($value === null || $value === '') return [null, null];

                return is_string($value) && in_array($value, $question['options'], true) ? [$value, null] : $invalid;
            case 'multi':
                if ($value === null || $value === []) return [null, null];
                if (! is_array($value) || ! array_is_list($value) || array_diff($value, $question['options'])) return $invalid;
                $value = array_values(array_unique($value));
                $none = $question['none'] ?? null;

                return [$none && in_array($none, $value, true) ? [$none] : $value, null];
            case 'text':
                if ($value === null) return [null, null];
                if (! is_string($value)) return $invalid;
                $value = trim($value);

                return $value === '' ? [null, null] : (mb_strlen($value) > 5000 ? [null, 'Gebruik maximaal 5000 tekens.'] : [$value, null]);
            case 'scale':
                if ($value === null || $value === '') return [null, null];

                return is_int($value) && $value >= 0 && $value <= 10 ? [$value, null] : $invalid;
            case 'matrix':
                if ($value === null || $value === []) return [null, null];
                if (! is_array($value)) return $invalid;
                $rows = array_column($question['rows'], 'id');
                $out = [];
                foreach ($value as $row => $option) {
                    if (! in_array($row, $rows, true) || ! in_array($option, $question['options'], true)) return $invalid;
                    $out[$row] = $option;
                }
                // Partly answered is a draft; a submission needs every row.
                return [count($out) === count($rows) ? $out : ($out ?: null), null];
        }

        return $invalid;
    }

    /** True when a matrix is answered for every row (clean() keeps partial matrices for drafts). */
    public function matrixComplete(array $question, mixed $value): bool
    {
        return is_array($value) && count(array_intersect(array_keys($value), array_column($question['rows'], 'id'))) === count($question['rows']);
    }

    /**
     * The advice from the answers: "follow_up" (Vervolgtraject aanbevolen) or "stable" (Paard is stabiel), with the
     * reasons in words the owner reads in the app.
     *
     * @return array{outcome: string, reasons: list<string>, improvements: ?string, acute: bool}
     */
    public function advice(array $definition, array $answers, int $threshold): array
    {
        $reasons = [];
        $lc = fn (string $s) => mb_strtolower(mb_substr($s, 0, 1)).mb_substr($s, 1);
        foreach ($definition['complaints'] as $complaint) {
            $k = $complaint['key'];
            $present = $answers["{$k}_present"] ?? null;
            $severity = $present === 'Nee' ? 0 : ($answers["{$k}_severity"] ?? null);
            $vs = $answers["{$k}_vs_start"] ?? null;
            $worse = in_array($vs, self::COMPLAINT_WORSE, true);
            if (! $worse && ! (is_int($severity) && $severity >= $threshold)) {
                continue;
            }
            $quote = $complaint['text'] !== '' ? ' (“'.$this->firstSentence($complaint['text']).'”)' : '';
            $sentence = ucfirst($complaint['short']).$quote.' ';
            $sentence .= $worse ? 'is ten opzichte van de start '.$lc($vs) : ($vs && $vs !== 'Moeilijk te beoordelen' ? 'is '.$lc($vs).', maar nog niet verdwenen' : 'is nog niet verdwenen');
            if ($present !== 'Nee' && ($freq = $answers["{$k}_freq"] ?? null) && ! in_array($freq, ['Moeilijk te beoordelen', 'Geen duidelijk patroon', 'Niet waargenomen'], true)) {
                $sentence .= '. Je ziet het nog '.$lc($freq);
            }
            if (is_int($severity) && $severity >= $threshold) {
                $sentence .= ", met een ernst van {$severity} op 10";
            }
            $impact = $answers["{$k}_impact"] ?? null;
            if ($impact && ! in_array($impact, ['Niet', 'Nauwelijks', 'Moeilijk te beoordelen'], true)) {
                $sentence .= ' en het beïnvloedt het dagelijks functioneren '.$lc($impact);
            }
            $reasons[] = $sentence.'.';
        }
        if (in_array($answers['general'] ?? null, self::GENERAL_WORSE, true)) {
            $reasons[] = 'Je beoordeelt de algemene gezondheid en het welzijn van '.$definition['horseName'].' als '.$lc($answers['general']).' ten opzichte van de start.';
        }
        if (($answers['new_complaint'] ?? null) === 'Ja') {
            $description = trim((string) ($answers['new_description'] ?? ''));
            $reasons[] = 'Sinds de start is er iets nieuws opgemerkt'.($description !== '' ? ': “'.$this->firstSentence($description).'”' : '')
                .(is_int($answers['new_severity'] ?? null) ? ', met een ernst van '.$answers['new_severity'].' op 10' : '').'.';
        }
        $acuteNone = collect($this->questions($definition))->firstWhere('id', 'acute')['none'] ?? null;
        $acute = array_values(array_filter((array) ($answers['acute'] ?? []), fn ($o) => $o !== $acuteNone));
        if ($acute) {
            $reasons[] = 'Er speelt op dit moment: '.implode(', ', array_map($lc, $acute)).'.';
        }
        $parts = collect($this->questions($definition))->firstWhere('id', 'parts');
        $better = collect($parts['rows'] ?? [])->filter(fn ($row) => (($answers['parts'] ?? [])[$row['id']] ?? null) === 'Verbeterd')->map(fn ($row) => $lc($row['label']))->values()->all();
        $improvements = $better ? 'Je zag verbetering in '.(count($better) > 1 ? implode(', ', array_slice($better, 0, -1)).' en '.end($better) : $better[0]).'.' : null;

        return ['outcome' => $reasons ? 'follow_up' : 'stable', 'reasons' => $reasons, 'improvements' => $improvements, 'acute' => (bool) $acute];
    }

    /**
     * Why it is worth continuing, in the owner's own answers: the reasons behind the advice first, then, until there are
     * three, complaints still present, parts that did not improve, the owner's priority and what was hard to keep up.
     * At least two when the answers give anything to say. @return list<string>
     */
    public function workPoints(array $definition, array $answers, array $reasons): array
    {
        $points = array_slice($reasons, 0, 3);
        $lc = fn (string $s) => mb_strtolower(mb_substr($s, 0, 1)).mb_substr($s, 1);
        $add = function (string $point) use (&$points) {
            if (count($points) < 3 && ! in_array($point, $points, true)) {
                $points[] = $point;
            }
        };
        foreach ($definition['complaints'] as $complaint) {
            $k = $complaint['key'];
            $present = $answers["{$k}_present"] ?? null;
            $mentioned = collect($points)->contains(fn ($p) => str_starts_with($p, ucfirst($complaint['short'])));
            if (! $mentioned && in_array($present, ['Ja', 'Af en toe'], true)) {
                $severity = $answers["{$k}_severity"] ?? null;
                $add(ucfirst($complaint['short']).($complaint['text'] !== '' ? ' (“'.$this->firstSentence($complaint['text']).'”)' : '')
                    .' is nog '.($present === 'Af en toe' ? 'af en toe ' : '').'aanwezig'.(is_int($severity) ? ", met een ernst van {$severity} op 10" : '').'.');
            }
        }
        $parts = collect(collect($this->questions($definition))->firstWhere('id', 'parts')['rows'] ?? []);
        foreach (['Verslechterd' => 'is verslechterd ten opzichte van de start', 'Onveranderd' => 'is nog niet verbeterd', 'Wisselend' => 'is nog wisselend'] as $rating => $phrase) {
            $rows = $parts->filter(fn ($row) => (($answers['parts'] ?? [])[$row['id']] ?? null) === $rating)->map(fn ($row) => $lc($row['label']))->values()->all();
            if ($rows) {
                $list = count($rows) > 1 ? implode(', ', array_slice($rows, 0, -1)).' en '.end($rows) : $rows[0];
                $add(ucfirst($list).' '.(count($rows) > 1 ? str_replace('is ', 'zijn ', $phrase) : $phrase).'.');
            }
        }
        $priority = trim((string) ($answers['priority'] ?? ''));
        if ($priority !== '') {
            $add('Voor jou heeft nu de meeste prioriteit: “'.$this->firstSentence($priority).'”.');
        }
        foreach (['comply_herbs' => 'het geven van de kruiden en producten', 'comply_nutrition' => 'het toepassen van de voedingsadviezen', 'comply_care' => 'het toepassen van de adviezen onder Zorg'] as $id => $what) {
            if (in_array($answers[$id] ?? null, ['Gedeeltelijk', 'Nauwelijks'], true)) {
                $add('Het lukte '.mb_strtolower($answers[$id]).' om '.$what.' vol te houden. In een nieuw herstelplan stemmen we dat af op wat voor jou haalbaar is.');
            }
        }

        return $points;
    }

    /** What went well, for the follow-up offer: improved parts and complaints that clearly decreased. @return list<string> */
    public function achievements(array $definition, array $answers): array
    {
        $out = [];
        $lc = fn (string $s) => mb_strtolower(mb_substr($s, 0, 1)).mb_substr($s, 1);
        foreach ($definition['complaints'] as $complaint) {
            $vs = $answers[$complaint['key'].'_vs_start'] ?? null;
            if (in_array($vs, ['Volledig verdwenen', 'Sterk verminderd'], true)) {
                $out[] = ucfirst($complaint['short']).($complaint['text'] !== '' ? ' (“'.$this->firstSentence($complaint['text']).'”)' : '').' is '.$lc($vs).'.';
            }
        }
        $improvements = $this->advice($definition, $answers, 11)['improvements'];
        if ($improvements) {
            $out[] = $improvements;
        }

        return $out;
    }

    private function firstSentence(string $text): string
    {
        $sentence = trim(preg_split('/(?<=[.!?])\s+/u', $text)[0] ?? $text);
        $sentence = rtrim($sentence, '.!? ');

        return mb_strlen($sentence) > 120 ? rtrim(mb_substr($sentence, 0, 117)).'…' : $sentence;
    }

    /**
     * The answers as readable sections for the admin and the PDF: each visible question with its answer.
     *
     * @return list<array{title: string, quote: ?string, start: ?string, items: list<array{label: string, value: string}>}>
     */
    public function readable(array $definition, array $answers, array $photoSlots = []): array
    {
        $complaints = collect($definition['complaints'])->keyBy('key');
        $sections = [];
        foreach ($definition['steps'] as $step) {
            if (empty($step['questions']) || ! $this->visible($step['showIf'] ?? null, $answers)) {
                continue;
            }
            $items = [];
            foreach ($step['questions'] as $question) {
                if ($question['type'] === 'note' || ! $this->visible($question['showIf'] ?? null, $answers)) {
                    continue;
                }
                if ($question['type'] === 'photos') {
                    $present = array_values(array_filter($question['slots'], fn ($slot) => in_array($slot['id'], $photoSlots, true)));
                    $items[] = ['label' => $question['label'], 'value' => $present ? implode(', ', array_column($present, 'label'))
                        .(($caption = $answers[$question['id'].'_caption'] ?? null) ? "\nToelichting: ".$caption : '') : 'Geen foto toegevoegd',
                        'photos' => array_column($present, 'id')];

                    continue;
                }
                $value = $answers[$question['id']] ?? null;
                if ($question['type'] === 'matrix') {
                    foreach ($question['rows'] as $row) {
                        $items[] = ['label' => $row['label'], 'value' => (string) (($value ?? [])[$row['id']] ?? 'Niet ingevuld')];
                    }

                    continue;
                }
                $text = match (true) {
                    $value === null => 'Niet ingevuld',
                    $question['type'] === 'scale' => $value.' / 10',
                    is_array($value) => implode("\n", array_map(fn ($o) => $o.(isset(($answers[$question['id'].'_details'] ?? [])[$o]) ? ': '.$answers[$question['id'].'_details'][$o] : ''), $value)),
                    default => (string) $value,
                };
                $items[] = ['label' => $question['label'], 'value' => $text];
            }
            $complaint = isset($step['complaint']) ? $complaints[$step['complaint']] : null;
            $sections[] = ['title' => $complaint ? $complaint['label'] : ($step['heading'] ?? $step['title']), 'quote' => $complaint['text'] ?? null,
                'start' => $complaint && $complaint['startSeverity'] !== null ? $complaint['startSeverity'].' / 10' : null, 'items' => $items];
        }

        return $sections;
    }
}
