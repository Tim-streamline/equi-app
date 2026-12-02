# EquiBoost gezondheidsevaluatie en vervolgtraject (plan, 2026-11-28)

Status: plan en teksten goedgekeurd, bouw nog niet gestart (behalve de EquiBoost-kaart en de naam "gezondheidsevaluatie").
Bestaande basis: `backend/docs/protocol-evaluations.md`.

## Besluiten

- De evaluatie heet voor de klant **gezondheidsevaluatie** en is in het belang van het eigen paard, geen review voor de therapeut.
- Opent 14 dagen vóór de geplande einddatum (dag 0). Invullen kan tot en met 7 dagen na die einddatum. Eindigt het traject op 2 december, dan kan de eigenaar invullen van 18 november tot en met 9 december, op Amsterdamse tijd.
- Vragen met schaal/keuze plus voor/na-vragen per klacht uit de intake (en t.o.v. de vorige evaluatie), gestructureerd opgeslagen voor latere AI-vergelijking. Vragenlijst wordt nog samen vormgegeven.
- Automatisch advies: **"Paard is stabiel"** of **"Vervolgtraject aanbevolen"**. Systeem slaat berekend en definitief advies op.
- De eigenaar ziet het advies standaard direct na inzending. Tijdens de testfase kan de admin "Advies automatisch tonen" uitschakelen om nieuwe adviezen eerst te bevestigen. Getoonde adviezen blijven zichtbaar en de therapeut kan ze aanpassen.
- Bij een zichtbaar vervolgadvies geldt 20% korting tot en met dezelfde laatste dag als voor het inzenden. Voor een traject dat op 2 december eindigt, vervalt de korting op 10 december om 00.00 uur in Amsterdam.
- Na betaling: vervolgaanvraag, binnen 5 werkdagen gepubliceerd. Voeding en Zorg (incl. beweging) worden overgenomen en kunnen worden aangevuld; Analyse wordt opnieuw ingevuld.
- Vanaf publicatie gedraagt het vervolg zich precies als een eerste EquiBoost-traject (startknop, bestellijst, meldingen, kaarten, bestaande publicatiemail). De cyclus herhaalt zich per traject.
- Eerdere trajecten: korte fasesamenvatting onder Account.
- Na de kortingsweek: weer de gewone EquiBoost-kaart.
- Na de inzenddeadline verdwijnt de open evaluatie van Home. Het paardenoverzicht toont "Evaluatie ontbreekt" voor het nieuwste gepubliceerde traject. De detailpagina toont ontbrekende evaluaties per traject.
- Vóór het versturen bevestigt de eigenaar de melding "Je evaluatie wordt verzonden en kan niet meer worden aangepast." Na inzending blijven de antwoorden en foto's leesbaar. De therapeut kan het advies aanpassen.
- Pop-up bij eerste keer openen van de app zolang de evaluatie openstaat; wegklikbaar, kaart op Home blijft.
- Betalen: alleen voorbereiden (aanvraagrecord met vaste kortingsprijs en aansluitpunt "betaling bevestigd"); geen eigen betaalsysteem. Verlengknop achter schakelaar; admin-knop "Markeer als betaald (test)".
- Bij advies "Paard is stabiel": geen kortingsmails.
- Mails zijn platte tekst zonder opmaak (geen vet).
- Kortingsmails staan achter een schakelaar en gaan pas aan als het betaalsysteem werkt; tot dan alleen de vier evaluatiemails.
- Wordt het advies laat bevestigd, dan worden kortingsmails van verstreken dagen overgeslagen; alleen de nog komende gaan uit.

## Mails (platte tekst, e-mail en push)

### Dag 0 — Onderwerp: Hoe nu verder met de gezondheid van [paard]?

Hey [naam],

De afgelopen drie maanden heb je gericht gewerkt aan de gezondheid van [paard]. Op [einddatum] loopt jullie EquiBoost traject af.

Hoe staat [paard] er inmiddels voor? Welke klachten zijn verminderd of verdwenen? Waar is nog ondersteuning nodig? En hoe zorg je ervoor dat je de behaalde vooruitgang vasthoudt?

Om te bepalen wat [paard] vanaf nu nodig heeft, staat er een persoonlijke gezondheidsevaluatie voor je klaar in de app.

Aan de hand van jouw antwoorden brengen we de huidige gezondheidssituatie van [paard] opnieuw in kaart. Zo krijg je inzicht in waar jullie nu staan en of verdere ondersteuning wenselijk is.

Vul de evaluatie uiterlijk [laatste inzenddag] in, zodat je weet hoe je na dit traject het beste verder kunt.

Je vindt de evaluatie op het startscherm van de app.

Groetjes,

Shelley
EquiApp

### Dag 5 — Onderwerp: Wat heeft [paard] na EquiBoost nodig?

Hey [naam],

De gezondheidsevaluatie van [paard] staat nog voor je klaar in de app.

De afgelopen drie maanden heb je gewerkt aan de gezondheid van [paard]. Nu is het belangrijk om te bepalen wat de volgende stap is.

Met de gezondheidsevaluatie brengen we in kaart hoe het nu met [paard] gaat, welke klachten zijn verbeterd, waar nog aandacht nodig is en hoe je de behaalde vooruitgang kunt vasthouden.

Vul de evaluatie uiterlijk [laatste inzenddag] in, zodat je straks met een gerust gevoel én een duidelijk advies verder kunt.

Je vindt de evaluatie op het startscherm van de app. Het invullen kost je ongeveer 10 minuten.

Groetjes,

Shelley
EquiApp

### Dag 6 — Onderwerp: Heb je de gezondheidsevaluatie van [paard] al ingevuld?

Hey [naam],

De gezondheidsevaluatie van [paard] staat nog voor je klaar.

Het is belangrijk om te beoordelen of de gezondheid van [paard] voldoende stabiel is of dat verdere ondersteuning nodig is. Zonder deze evaluatie kunnen we je niet adviseren over hoe je het beste verder kunt na EquiBoost.

Vul de evaluatie uiterlijk [laatste inzenddag] in. Je vindt deze op het startscherm van de app.

Groetjes,

Shelley
EquiApp

### Dag 7 — Onderwerp: Je gezondheidsevaluatie voor [paard] staat klaar

Hey [naam],

Heb je al tijd gehad om de gezondheidsevaluatie van [paard] in te vullen?

Na drie maanden EquiBoost wil je natuurlijk weten hoe je de gezondheid van [paard] het beste kunt blijven ondersteunen. Wat kun je afbouwen, waarmee kun je het beste doorgaan en is er misschien nog aanvullende ondersteuning nodig?

Op basis van de gezondheidsevaluatie ontvang je een persoonlijk advies over hoe je na de laatste fase van dit herstelplan het beste verder kunt.

Als uit je evaluatie een vervolgadvies komt, krijg je tot en met [laatste kortingsdag] 20% korting op een aansluitend EquiBoost-traject.

Vul je evaluatie uiterlijk [laatste inzenddag] in. Je vindt deze op het startscherm van de app.

Groetjes,

Shelley
EquiApp

## Kortingsmails

Alleen bij een zichtbaar advies "Vervolgtraject aanbevolen", een ingediende evaluatie en zolang er nog geen vervolgtraject is.

### Dag 5 na de einddatum — Onderwerp: Geef het herstelproces van [paard] de tijd die nodig is

Hey [naam],

Jullie eerste drie maanden EquiBoost zitten erop! Uit de gezondheidsevaluatie blijkt dat [paard] nog baat heeft bij verdere ondersteuning.

Sommige herstelprocessen hebben simpelweg meer tijd nodig. Met een vervolgtraject kunnen we voortbouwen op de stappen die jullie al hebben gezet en gericht aandacht besteden aan wat [paard] nu nog nodig heeft.

Omdat je al een EquiBoost traject hebt doorlopen, ontvang je tot en met [laatste kortingsdag] 20% korting op je vervolgtraject. Je betaalt daarmee [kortingsprijs] in plaats van [normale prijs].

Wil je verder aan de slag met de gezondheid van [paard]? Je persoonlijke advies en de mogelijkheid om te verlengen staan voor je klaar in de app.

Groetjes,

Shelley
EquiApp

### Dag 6 na de einddatum — Onderwerp: Nog één dag 20% korting op het vervolgtraject van [paard]

Hey [naam],

Even een kleine reminder: morgen verloopt je 20% korting op het EquiBoost vervolgtraject van [paard].

Met een vervolgtraject bouwen we verder op wat jullie de afgelopen drie maanden hebben bereikt en stemmen we het nieuwe herstelplan af op wat [paard] op dit moment nodig heeft. Zo blijf je doelgericht werken aan een zo gezond en stabiel mogelijk paard.

Verleng je uiterlijk morgen? Dan betaal je [kortingsprijs] in plaats van [normale prijs].

Je persoonlijke advies en de mogelijkheid om te verlengen staan voor je klaar in de app.

Groetjes,

Shelley
EquiApp

### Dag 7 na de einddatum — Onderwerp: Laatste dag: 20% korting op het vervolgtraject van [paard]

Hey [naam],

Nog één laatste reminder! Vandaag kun je nog gebruikmaken van de 20% korting op het EquiBoost vervolgtraject van [paard].

Wil je de komende drie maanden verder werken aan de gezondheid van [paard], met een nieuw persoonlijk herstelplan dat aansluit op de huidige gezondheidssituatie?

Dan betaal je vandaag nog [kortingsprijs] in plaats van [normale prijs]. Vanaf morgen geldt weer de reguliere prijs.

Je kunt het vervolgtraject direct starten via de app.

Groetjes,

Shelley
EquiApp

## Vragenlijst (versie 2026-11-28)

### 1. Algemene gezondheid en welzijn

1. Hoe beoordeel je de algemene gezondheid en het welzijn van [paard] ten opzichte van de start van het traject?
   Sterk verbeterd / Enigszins verbeterd / Onveranderd / Enigszins verslechterd / Sterk verslechterd / Wisselend / Moeilijk te beoordelen
2. Waar baseer je jouw beoordeling op? (open)
3. Hoe beoordeel je onderstaande onderdelen ten opzichte van de start van het traject?
   Per onderdeel: Verbeterd / Onveranderd / Verslechterd / Wisselend / Niet te beoordelen
   - Energie en vitaliteit
   - Lichamelijk comfort
   - Bewegingsvrijheid en soepelheid
   - Fysieke belastbaarheid
   - Gemoedstoestand
   - Omgang met stress en prikkels
   - Sociaal gedrag
   - Rust- en slaapgedrag
4. Zijn er sinds de start van het traject nieuwe klachten, gedragingen of lichamelijke bijzonderheden opgemerkt? Ja / Nee / Weet ik niet zeker

### 2. De klachten: toen en nu

Herhaalt zich voor de belangrijkste klacht/hulpvraag uit de intake en, indien ingevuld, voor subklacht/hulpvraag 2.
Intro: Je gaf bij de start van het traject het volgende aan: "[antwoord intake]"

1. Is deze klacht op dit moment nog aanwezig? Ja / Nee / Af en toe / Moeilijk te beoordelen
2. Hoe vaak heb je deze klacht de afgelopen vier weken waargenomen?
   Continu / Dagelijks / Meerdere keren per week / Ongeveer één keer per week / Enkele keren per maand / Eenmalig / Niet waargenomen / Geen duidelijk patroon / Moeilijk te beoordelen
3. Hoe ernstig is de klacht wanneer deze aanwezig is? Schaal 0–10 (0 = afwezig, 10 = zeer ernstig aanwezig)
4. In welke mate beïnvloedt deze klacht het dagelijks functioneren van [paard]?
   Niet / Nauwelijks / Enigszins / In sterke mate / In zeer sterke mate / Moeilijk te beoordelen
5. Hoe beoordeel je de klacht ten opzichte van de start van het traject?
   Volledig verdwenen / Sterk verminderd / Enigszins verminderd / Onveranderd / Enigszins verergerd / Sterk verergerd / Moeilijk te beoordelen
6. Hoe is het verloop van de klacht gedurende de afgelopen drie maanden geweest?
   Geleidelijk verminderd / Geleidelijk verergerd / Vrijwel constant gebleven / Afwisselend beter en slechter / Tijdelijk verdwenen en teruggekeerd / Verdwenen en niet meer teruggekeerd / Geen duidelijk verloop herkenbaar / Moeilijk te beoordelen
7. Zijn er specifieke momenten, situaties of omstandigheden waarin de klacht meer of minder aanwezig is? Ja / Nee / Weet ik niet (bij ja: open)
8. Zijn er nog bijzonderheden over deze klacht die je wilt toelichten? (open)

Daarna:
- Zijn er sinds de start van het traject klachten of bijzonderheden ontstaan die nog niet eerder zijn besproken? Ja / Nee / Weet ik niet (bij ja: nieuw klachtenblok)
- Welke klachten of aandachtspunten hebben voor jou op dit moment de meeste prioriteit? (open)

### 3. Hoe gingen de afgelopen maanden?

- Hoe goed lukte het om de kruiden en producten uit het herstelplan te geven? Altijd / Meestal / Wisselend / Weinig
- Hoe goed lukte het om de adviezen onder "Voeding" uit te voeren? (zelfde schaal)
- Hoe goed lukte het om de adviezen onder "Zorg" uit te voeren? (zelfde schaal)

### 4. Is er iets veranderd?

- Is er de afgelopen drie maanden iets veranderd? Meerkeuze: Verhuisd / Andere huisvesting of weidegang / Ander hooi of voer / Training veranderd / Ziekte of blessure / Nieuwe medicatie / Dierenarts geweest / Geen van deze. Per aangevinkte optie een toelichtingsveld.
- Speelt er NU iets van het volgende? (acute-klachtenvraag uit de intake, zelfde opties)

### 5. Foto's (optioneel)

Actuele foto's van [paard] en "Is je klacht zichtbaar?", met dezelfde uitleg als in de intake.

## Adviesregels

"Vervolgtraject aanbevolen" als één van deze geldt:
- een klacht scoort nu 4 of hoger (ernst);
- een klacht is onveranderd of verergerd t.o.v. de start;
- er is een nieuwe klacht of een acuut signaal;
- de algemene gezondheid is "Enigszins verslechterd" of "Sterk verslechterd".

"Paard is stabiel" als alle klachten nu 3 of lager scoren en er geen nieuwe klachten zijn.
Grenzen instelbaar in de admin.

Acuut signaal: altijd een melding in de admin, los van het advies. Upsell blijft mogelijk; de therapeut beoordeelt daarna of het vervolgprotocol al kan starten.

## Aanpassingen na mockup-feedback (2026-11-28)

- Alle vragen zijn verplicht, behalve vragen gemarkeerd als "optioneel" (toelichtingen bij een klacht/nieuwe klacht en "Is je klacht zichtbaar?"). Bij "Volgende" met open vragen worden die rood gemarkeerd.
- Nieuwe klacht: alleen de vraag in sectie 1; bij "Ja" volgt een apart blok (omschrijving, sinds wanneer, hoe vaak, ernst 0–10, invloed, momenten, toelichting). Melding in sectie 1: "Later in de evaluatie vragen we je deze nieuwe klacht kort te beschrijven."
- Klacht "nog aanwezig?" = Nee: de vragen hoe vaak, ernst en invloed verschijnen niet (ernst telt als 0), zonder extra melding. Bij de andere antwoorden klapt "Hoe vaak…" open.
- Stap 3 intro: "Jouw ervaringen helpen ons om de ontwikkeling van [paard] beter te begrijpen en het vervolgadvies af te stemmen op wat [paard] nodig heeft en wat voor jou haalbaar is."
- Stap 3 vragen:
  - In hoeverre is het gelukt om de kruiden en producten uit het herstelplan volgens advies te geven?
  - In hoeverre is het gelukt om de adviezen onder het kopje "Voeding" toe te passen?
  - In hoeverre is het gelukt om de adviezen onder het kopje "Zorg" toe te passen?
  - Heb je bijzonderheden opgemerkt bij het geven van de kruiden of producten? Ja / Nee / Weet ik niet zeker / Niet van toepassing (bij ja: toelichting)
- Stap 4: optie "Overig" met toelichtingsveld.
- Foto's: zelfde vormgeving en techniek als de intake (ConfiguredPhotoField). Actuele foto's links/rechts/voor/achter verplicht, met dezelfde instructies. "Is je klacht zichtbaar?" optioneel: "Voeg alleen een foto toe als je klacht zichtbaar is."
- Uitkomst "Vervolgtraject aanbevolen": tekst van de gebruiker; "Waarom adviseren we een vervolgtraject?" wordt automatisch opgebouwd uit de antwoorden (verbeterde onderdelen + per klacht status, frequentie, ernst en invloed; nieuwe klacht; acute klacht). Knop: "Bekijk het vervolgtraject →".
- Uitkomst "Paard is stabiel": tekst van de gebruiker, knop "Bekijk de bibliotheek".
- Stap 3 "bijzonderheden": opties Ja / Nee / Weet ik niet zeker; toelichting bij Ja en bij Weet ik niet zeker.
- Stap 4 titel: "Veranderingen in voeding, huisvesting en verzorging". Vraag: "Zijn er de afgelopen drie maanden veranderingen geweest in de leefomgeving, voeding, beweging of verzorging van je paard?" Hint: "Je kunt meerdere antwoorden selecteren." Opties: Andere huisvesting of weidegang / Ander hooi of voer / Training veranderd / Verandering in hoefverzorging of beslag / Verandering in dagelijkse routine / Stressvolle gebeurtenis / Ziekte of blessure / Nieuwe medicatie / Medicatie aangepast of gestopt / Vaccinatie of ontworming / Gebitsbehandeling gehad / Dierenarts geweest / Behandeling door een andere therapeut / Verandering in eigenaar, verzorger of ruiter / Overig / Geen van deze. Bij elke gekozen optie een kort toelichtingsveld.
- Uitkomst "Vervolgtraject aanbevolen": groen vlak (zoals "stabiel"), niet geel.
- Stap 3 antwoordopties: Volledig / Grotendeels / Gedeeltelijk / Nauwelijks.
- "Moeilijk te beoordelen" telt niet mee in de regels en leidt niet tot verplichte handmatige controle.
- Ernstschaal 0–10 wordt door de gebruiker zelf aan de intake toegevoegd via de admin (geen codewerk).

## Koppeling met de intake (staging, uitgelezen 2026-11-28)

Sectie "Klacht & hulpvraag":
- `hulpvraag` — Wat is je belangrijkste klacht of hulpvraag? → klachtblok 1, ernst bij start: `cijfer-ernst-klacht` (number, niet verplicht).
- `subklacht` — Is er een subklacht / hulpvraag 2? → klachtblok 2 (alleen als ingevuld), ernst bij start: `cijfer-ernst-klacht2` (number, niet verplicht, geen show_if).
- Ook bruikbaar: `klacht-frequentie`, `klacht-ontwikkeling`, `klacht-invloed`, `wens`, `acuut`, `thema`.

Aandachtspunten: het type `number` is een vrij getallenveld zonder grens 0–10; `cijfer-ernst-klacht2` verschijnt ook zonder subklacht; `cijfer-ernst-klacht` heeft dezelfde volgorde (1) als `begonnen-wanneer`. Intakes van vóór 28-11-2026 hebben geen startscore; de evaluatie moet daar zonder kunnen.

Besluiten intake (2026-11-28):
- Bouwen: vraagtype "schaal 0–10" in de intake (zelfde knoppen als de evaluatie); gebruiker zet `cijfer-ernst-klacht` en `cijfer-ernst-klacht2` daarna in de admin op dit type.
- Bouwen: show_if-voorwaarde "ingevuld" voor tekstvelden, zodat `cijfer-ernst-klacht2` alleen verschijnt als `subklacht` is ingevuld.
- `cijfer-ernst-klacht` verplicht; `cijfer-ernst-klacht2` verplicht wanneer zichtbaar (verplicht telt alleen voor zichtbare vragen — bij de bouw ook server-side controleren).

Uitgevoerd op staging (2026-11-28, via admin):
- `cijfer-ernst-klacht`: radio 0–10, verplicht, volgorde 1.
- Nieuw: `heeft-subklacht` (radio Ja/Nee, verplicht) "Is er sprake van een subklacht / hulpvraag 2?".
- `subklacht`: blijft textarea; label "Wat is je subklacht / hulpvraag 2?"; alleen bij heeft-subklacht = Ja; dan verplicht.
- `cijfer-ernst-klacht2`: radio 0–10; alleen bij heeft-subklacht = Ja; dan verplicht.
- Actieve vragen in "Klacht & hulpvraag" doorgenummerd (0–27) zonder dubbele volgnummers.
- Er is (nog) geen productie: staging is de omgeving voor testgebruikers. De rij knoppen 0–10 zit in de app-code van deze branch.

## Besluiten mockups vervolg (2026-11-28)

- Automatisch advies staat standaard aan (eigenaar ziet het direct; schakelaar in de admin om terug te gaan naar eerst controleren).
- Mails en pushberichten noemen de laatste inzenddag per traject. De herinneringen op dagen 5, 6 en 7 na opening vallen vóór die deadline.
- Foto's: alleen uploadvakken (links/rechts/voor/achter verplicht, klacht optioneel); geen intakefoto's ernaast.
- Vervolgaanbod: opbouw zoals mockup; teksten aanpasbaar in de admin. Alleen zichtbaar binnen de kortingstermijn; daarna verdwijnt de pagina en koopt de eigenaar EquiBoost zoals een basic member.
- Pop-up: elke keer dat de app opent zolang de evaluatie niet is verstuurd; wegklikbaar, kaart op Home blijft.
- Eerdere trajecten: onder Account, per paard (paardkeuze bovenaan, standaard het geselecteerde paard).
- Vervolgaanbod in EquiApp-stijl (Source Sans 3, donkergroene kop, witte kaarten, mintgroene knop); geen gouden kortingsbadge/knop. Knoptekst: "Verleng EquiBoost voor [paard]" (aanpasbaar in de admin).
- Inzenden en de vervolgkorting sluiten tegelijk, na de zevende kalenderdag na de laatste geplande trajectdag. Daarna verdwijnt een oningediende evaluatie uit Home en krijgt ze het adminlabel "Evaluatie ontbreekt".
- Eerdere trajecten: links "Bekijk gezondheidsevaluatie" en "Bekijk adviezen van toen" (alleen lezen).
- "Wat je krijgt" (standaardtekst, aanpasbaar in de admin):
  - Gericht verder werken aan de klachten die [paard] nog in de weg staan.
  - Werken aan een duurzaam herstel met een nieuw op maat gemaakt herstelplan, afgestemd op wat [paard] nú nodig heeft.
  - Nog meer rust en vertrouwen in de keuzes die je dagelijks maakt voor de gezondheid van [paard].
  - Drie maanden lang houvast, structuur en inzicht in de verdere gezondheidsontwikkeling van [paard].
- "In 3 stappen verder met EquiBoost" (standaardtekst, aanpasbaar in de admin):
  1. Verleng jouw EquiBoost-traject — Profiteer van je persoonlijke vervolgkorting en rond je aanvraag eenvoudig af in de app.
  2. Wij gaan voor [paard] aan de slag — Op basis van de gezondheidsevaluatie stellen we binnen 5 werkdagen een nieuw op maat gemaakt herstelplan samen, afgestemd op wat [paard] nu nodig heeft.
  3. Bouw verder aan de gezondheid van [paard] — Je ontvangt een seintje zodra je nieuwe herstelplan klaarstaat. Bestel de benodigde producten en start zodra alles in huis is. De app begeleidt je weer stap voor stap.
- Korting vervolgtraject: 20% (was 10%), één instelling in de code (ProtocolEvaluation::FOLLOW_UP_DISCOUNT_PERCENT); mails, app en aanbod volgen die.
- Veelgestelde vragen vervolgaanbod (standaardtekst, aanpasbaar in de admin):
  - Mijn paard is al enorm verbeterd. Is een vervolgtraject dan wel nodig? — Wanneer je verbeteringen ziet, wil je natuurlijk vooral dat ze ook blijven. Dat klachten verminderen, betekent niet automatisch dat het herstelproces van binnenuit ook al is afgerond. Met het vervolgtraject bouwen we voort op wat jullie al hebben bereikt, met als doel de gezondheid van [paard] verder te versterken en de kans op terugkerende klachten te verkleinen.
  - Wat als ik nog niet de resultaten heb bereikt waarop ik had gehoopt? — Ieder paard herstelt in zijn eigen tempo. Zeker wanneer klachten al langere tijd spelen, kan het lichaam meer tijd nodig hebben. De gezondheidsevaluatie geeft ons waardevolle inzichten in hoe [paard] zich de afgelopen drie maanden heeft ontwikkeld. Die informatie nemen we mee bij het samenstellen van het nieuwe herstelplan.
  - Kan ik niet gewoon doorgaan met mijn huidige herstelplan? — De behoeften van [paard] kunnen gedurende het herstelproces veranderen. Wat drie maanden geleden nodig was, hoeft nu niet meer de beste ondersteuning te zijn. Daarom stemmen we het vervolgtraject af op de huidige gezondheidssituatie van [paard].
  - Moet ik straks weer allemaal nieuwe producten aanschaffen? — Welke producten je nodig hebt, hangt af van het nieuwe herstelplan. Het kan heel goed zijn dat bepaalde producten uit je huidige traject ook onderdeel zijn van het vervolgtraject.
  - Moet ik opnieuw een uitgebreide intake invullen? — Nee! We kennen [paard] inmiddels en hebben dankzij jouw weekupdates en gezondheidsevaluatie inzicht in de ontwikkeling van de afgelopen drie maanden. Je hoeft dus niet opnieuw van voren af aan te beginnen, omdat we je gezondheidsevaluatie gebruiken als de basis voor je nieuwe herstelplan.
  - Zit ik daarna ergens aan vast? — Nee, het vervolgtraject duurt drie maanden en wordt niet automatisch verlengd. Na afloop kijken we opnieuw hoe [paard] ervoor staat en welke ondersteuning eventueel nog wenselijk is.
  - Kan ik nu verlengen en op een later moment starten? — Na je verlenging gaan we direct aan de slag met het nieuwe herstelplan voor [paard], op basis van de huidige gezondheidssituatie. Je hebt uiteraard de tijd om de benodigde producten in huis te halen. We adviseren wel om daarna zo snel mogelijk te starten, zodat het herstelplan blijft aansluiten bij de actuele behoeften van [paard].
  - Waarom krijg ik 20% korting? — Omdat we [paard] inmiddels kennen, hoeven we niet opnieuw een uitgebreide intake en eerste gezondheidsanalyse uit te voeren. We kunnen direct voortbouwen op het eerdere traject en de uitkomsten van de gezondheidsevaluatie. Dit voordeel berekenen we graag aan jou door. Daarom ontvang je als bestaande EquiBoost-deelnemer tijdelijk 20% korting op je vervolgtraject.
- Kop vervolgaanbod: label "Jouw persoonlijke vervolgadvies", kop "Op naar een nóg gezondere [paard]", vetgedrukt: "Op basis van de gezondheidsevaluatie adviseren we om het EquiBoost-traject met drie maanden voort te zetten.", daarna: "Met een nieuw, op maat gemaakt herstelplan bouwen we voort op het afgelopen traject en werken we gericht verder aan wat jij het allerliefste wilt: een paard dat lekker in zijn vel zit en waar je zorgeloos van kunt genieten."
- Kop vervolgaanbod (vervangt vorige): "Op naar een nóg gezondere [paard]"; vetgedrukt: "Op basis van de gezondheidsevaluatie adviseren we om het EquiBoost traject te verlengen."; daarna twee alinea's: "De afgelopen drie maanden stonden in het teken van het versterken van de basisgezondheid van [paard]. Die basis vormt het vertrekpunt voor de volgende fase." en "Met een op maat gemaakt vervolgplan bouwen we hier gericht op voort, afgestemd op de gezondheidsontwikkeling van [paard] en de aandachtspunten die er nog zijn."
- Redenen om door te gaan: altijd 2 à 3 punten uit de evaluatie (eerst de adviesregels, aangevuld met klachten die nog aanwezig zijn, onderdelen zonder verbetering, de prioriteit van de eigenaar en wat lastig vol te houden was). Gebruikt op het adviesscherm en het vervolgaanbod.
