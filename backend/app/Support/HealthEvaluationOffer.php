<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The texts of the follow-up offer page, editable in the admin. [paard] is replaced by the horse's name in the app,
 * [korting] by the discount percentage. Missing or empty texts fall back to the defaults (approved 28-11-2026).
 */
class HealthEvaluationOffer
{
    public const DEFAULTS = [
        'heroEyebrow' => 'Jouw persoonlijke vervolgadvies',
        'heroTitle' => 'Op naar een nóg gezondere [paard]',
        // Shown in bold.
        'heroLead' => 'Op basis van de gezondheidsevaluatie adviseren we om het EquiBoost traject te verlengen.',
        // A blank line starts a new paragraph.
        'heroBody' => "De afgelopen drie maanden stonden in het teken van het versterken van de basisgezondheid van [paard]. Die basis vormt het vertrekpunt voor de volgende fase.\n\nMet een op maat gemaakt vervolgplan bouwen we hier gericht op voort, afgestemd op de gezondheidsontwikkeling van [paard] en de aandachtspunten die er nog zijn.",
        'achievedTitle' => 'Wat jullie al hebben bereikt',
        'workTitle' => 'Waar we nog aan werken',
        'includesTitle' => 'Wat je krijgt',
        'includes' => [
            'Gericht verder werken aan de klachten die [paard] nog in de weg staan.',
            'Werken aan een duurzaam herstel met een nieuw op maat gemaakt herstelplan, afgestemd op wat [paard] nú nodig heeft.',
            'Nog meer rust en vertrouwen in de keuzes die je dagelijks maakt voor de gezondheid van [paard].',
            'Drie maanden lang houvast, structuur en inzicht in de verdere gezondheidsontwikkeling van [paard].',
        ],
        'priceLabel' => 'Jouw prijs voor het vervolgtraject',
        'priceNote' => 'Als deelnemer aan EquiBoost',
        'stepsTitle' => 'In 3 stappen verder met EquiBoost',
        'steps' => [
            ['title' => 'Verleng jouw EquiBoost-traject', 'body' => 'Profiteer van je persoonlijke vervolgkorting en rond je aanvraag eenvoudig af in de app.'],
            ['title' => 'Wij gaan voor [paard] aan de slag', 'body' => 'Op basis van de gezondheidsevaluatie stellen we binnen 5 werkdagen een nieuw op maat gemaakt herstelplan samen, afgestemd op wat [paard] nu nodig heeft.'],
            ['title' => 'Bouw verder aan de gezondheid van [paard]', 'body' => 'Je ontvangt een seintje zodra je nieuwe herstelplan klaarstaat. Bestel de benodigde producten en start zodra alles in huis is. De app begeleidt je weer stap voor stap.'],
        ],
        'faqTitle' => 'Veelgestelde vragen',
        'faqs' => [
            ['question' => 'Mijn paard is al enorm verbeterd. Is een vervolgtraject dan wel nodig?', 'answer' => 'Wanneer je verbeteringen ziet, wil je natuurlijk vooral dat ze ook blijven. Dat klachten verminderen, betekent niet automatisch dat het herstelproces van binnenuit ook al is afgerond. Met het vervolgtraject bouwen we voort op wat jullie al hebben bereikt, met als doel de gezondheid van [paard] verder te versterken en de kans op terugkerende klachten te verkleinen.'],
            ['question' => 'Wat als ik nog niet de resultaten heb bereikt waarop ik had gehoopt?', 'answer' => 'Ieder paard herstelt in zijn eigen tempo. Zeker wanneer klachten al langere tijd spelen, kan het lichaam meer tijd nodig hebben. De gezondheidsevaluatie geeft ons waardevolle inzichten in hoe [paard] zich de afgelopen drie maanden heeft ontwikkeld. Die informatie nemen we mee bij het samenstellen van het nieuwe herstelplan.'],
            ['question' => 'Kan ik niet gewoon doorgaan met mijn huidige herstelplan?', 'answer' => 'De behoeften van [paard] kunnen gedurende het herstelproces veranderen. Wat drie maanden geleden nodig was, hoeft nu niet meer de beste ondersteuning te zijn. Daarom stemmen we het vervolgtraject af op de huidige gezondheidssituatie van [paard].'],
            ['question' => 'Moet ik straks weer allemaal nieuwe producten aanschaffen?', 'answer' => 'Welke producten je nodig hebt, hangt af van het nieuwe herstelplan. Het kan heel goed zijn dat bepaalde producten uit je huidige traject ook onderdeel zijn van het vervolgtraject.'],
            ['question' => 'Moet ik opnieuw een uitgebreide intake invullen?', 'answer' => 'Nee! We kennen [paard] inmiddels en hebben dankzij jouw weekupdates en gezondheidsevaluatie inzicht in de ontwikkeling van de afgelopen drie maanden. Je hoeft dus niet opnieuw van voren af aan te beginnen, omdat we je gezondheidsevaluatie gebruiken als de basis voor je nieuwe herstelplan.'],
            ['question' => 'Zit ik daarna ergens aan vast?', 'answer' => 'Nee, het vervolgtraject duurt drie maanden en wordt niet automatisch verlengd. Na afloop kijken we opnieuw hoe [paard] ervoor staat en welke ondersteuning eventueel nog wenselijk is.'],
            ['question' => 'Kan ik nu verlengen en op een later moment starten?', 'answer' => 'Na je verlenging gaan we direct aan de slag met het nieuwe herstelplan voor [paard], op basis van de huidige gezondheidssituatie. Je hebt uiteraard de tijd om de benodigde producten in huis te halen. We adviseren wel om daarna zo snel mogelijk te starten, zodat het herstelplan blijft aansluiten bij de actuele behoeften van [paard].'],
            ['question' => 'Waarom krijg ik [korting]% korting?', 'answer' => 'Omdat we [paard] inmiddels kennen, hoeven we niet opnieuw een uitgebreide intake en eerste gezondheidsanalyse uit te voeren. We kunnen direct voortbouwen op het eerdere traject en de uitkomsten van de gezondheidsevaluatie. Dit voordeel berekenen we graag aan jou door. Daarom ontvang je als bestaande EquiBoost-deelnemer tijdelijk [korting]% korting op je vervolgtraject.'],
        ],
        'button' => 'Verleng EquiBoost voor [paard]',
        // Until paying works in the app, pressing the button shows this message.
        'unavailable' => 'Verlengen via de app is binnenkort mogelijk. Neem tot die tijd contact op met je therapeut en vermeld dat je wilt verlengen.',
    ];

    public function content(): array
    {
        $stored = json_decode((string) (DB::table('protocol_evaluation_settings')->where('id', 1)->value('offer_content') ?? 'null'), true);

        return array_replace(self::DEFAULTS, array_filter(is_array($stored) ? $stored : [], fn ($v) => $v !== '' && $v !== null && $v !== []));
    }

    /** @throws ValidationException */
    public function save(array $content): void
    {
        $clean = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = $content[$key] ?? null;
            if (is_string($default)) {
                $clean[$key] = mb_substr(trim((string) $value), 0, 2000);
            } elseif ($key === 'includes') {
                $clean[$key] = array_values(array_filter(array_map(fn ($v) => mb_substr(trim((string) $v), 0, 500), (array) $value)));
            } else {
                $fields = $key === 'steps' ? ['title', 'body'] : ['question', 'answer'];
                $clean[$key] = array_values(array_filter(array_map(fn ($row) => array_combine($fields, array_map(fn ($f) => mb_substr(trim((string) (($row ?? [])[$f] ?? '')), 0, 2000), $fields)), (array) $value),
                    fn ($row) => $row[$fields[0]] !== '' && $row[$fields[1]] !== ''));
            }
        }
        if ($clean['button'] === '') {
            throw ValidationException::withMessages(['offer.button' => 'Vul een knoptekst in.']);
        }
        DB::table('protocol_evaluation_settings')->where('id', 1)->update(['offer_content' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }
}
