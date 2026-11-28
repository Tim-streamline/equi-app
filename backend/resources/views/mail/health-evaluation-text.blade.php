Hey {!! $name !!},

@switch($kind)
@case('open')
De afgelopen drie maanden heb je gericht gewerkt aan de gezondheid van {!! $horseName !!}. Op {!! $endDate !!} loopt jullie EquiBoost traject af.

Hoe staat {!! $horseName !!} er inmiddels voor? Welke klachten zijn verminderd of verdwenen? Waar is nog ondersteuning nodig? En hoe zorg je ervoor dat je de behaalde vooruitgang vasthoudt?

Om te bepalen wat {!! $horseName !!} vanaf nu nodig heeft, staat er een persoonlijke gezondheidsevaluatie voor je klaar in de app.

Aan de hand van jouw antwoorden brengen we de huidige gezondheidssituatie van {!! $horseName !!} opnieuw in kaart. Zo krijg je inzicht in waar jullie nu staan en of verdere ondersteuning wenselijk is.

Vul de evaluatie uiterlijk {!! $deadline !!} in, zodat je weet hoe je na dit traject het beste verder kunt.

Je vindt de evaluatie op het startscherm van de app.
@break
@case('reminder_5')
De gezondheidsevaluatie van {!! $horseName !!} staat nog voor je klaar in de app.

De afgelopen drie maanden heb je gewerkt aan de gezondheid van {!! $horseName !!}. Nu is het belangrijk om te bepalen wat de volgende stap is.

Met de gezondheidsevaluatie brengen we in kaart hoe het nu met {!! $horseName !!} gaat, welke klachten zijn verbeterd, waar nog aandacht nodig is en hoe je de behaalde vooruitgang kunt vasthouden.

Vul de evaluatie uiterlijk {!! $deadline !!} in, zodat je straks met een gerust gevoel én een duidelijk advies verder kunt.

Je vindt de evaluatie op het startscherm van de app. Het invullen kost je ongeveer 10 minuten.
@break
@case('reminder_6')
Morgen is de laatste dag om de gezondheidsevaluatie van {!! $horseName !!} in te vullen.

Het is belangrijk om te beoordelen of de gezondheid van {!! $horseName !!} voldoende stabiel is of dat verdere ondersteuning nodig is. Zonder deze evaluatie kunnen we je niet adviseren over hoe je het beste verder kunt na EquiBoost.

Zorg er daarom voor dat je de evaluatie uiterlijk morgen invult. Je vindt deze op het startscherm van de app.
@break
@case('reminder_7')
Even een belangrijke reminder: vandaag is de laatste dag om de gezondheidsevaluatie van {!! $horseName !!} in te vullen!

Na drie maanden EquiBoost wil je natuurlijk weten hoe je de gezondheid van {!! $horseName !!} het beste kunt blijven ondersteunen. Wat kun je afbouwen, waarmee kun je het beste doorgaan en is er misschien nog aanvullende ondersteuning nodig?

Op basis van de gezondheidsevaluatie ontvang je een persoonlijk advies over hoe je na de laatste fase van dit herstelplan het beste verder kunt.

Mocht {!! $horseName !!} baat hebben bij verdere ondersteuning, dan kun je het herstelproces zonder onderbreking voortzetten. Als deelnemer aan EquiBoost ontvang je 20% korting op een aansluitend vervolgtraject.

Vergeet dus niet om vandaag nog de evaluatie in te vullen! Je vindt deze op het startscherm van de app.
@break
@case('discount_5')
Jullie eerste drie maanden EquiBoost zitten erop! Uit de gezondheidsevaluatie blijkt dat {!! $horseName !!} nog baat heeft bij verdere ondersteuning.

Sommige herstelprocessen hebben simpelweg meer tijd nodig. Met een vervolgtraject kunnen we voortbouwen op de stappen die jullie al hebben gezet en gericht aandacht besteden aan wat {!! $horseName !!} nu nog nodig heeft.

Omdat je al een EquiBoost traject hebt doorlopen, ontvang je tot en met {!! $discountUntil !!} 20% korting op je vervolgtraject. Je betaalt daarmee {!! $discountPrice !!} in plaats van {!! $regularPrice !!}.

Wil je verder aan de slag met de gezondheid van {!! $horseName !!}? Je persoonlijke advies en de mogelijkheid om te verlengen staan voor je klaar in de app.
@break
@case('discount_6')
Even een kleine reminder: morgen verloopt je 20% korting op het EquiBoost vervolgtraject van {!! $horseName !!}.

Met een vervolgtraject bouwen we verder op wat jullie de afgelopen drie maanden hebben bereikt en stemmen we het nieuwe herstelplan af op wat {!! $horseName !!} op dit moment nodig heeft. Zo blijf je doelgericht werken aan een zo gezond en stabiel mogelijk paard.

Verleng je uiterlijk morgen? Dan betaal je {!! $discountPrice !!} in plaats van {!! $regularPrice !!}.

Je persoonlijke advies en de mogelijkheid om te verlengen staan voor je klaar in de app.
@break
@case('discount_7')
Nog één laatste reminder! Vandaag kun je nog gebruikmaken van de 20% korting op het EquiBoost vervolgtraject van {!! $horseName !!}.

Wil je de komende drie maanden verder werken aan de gezondheid van {!! $horseName !!}, met een nieuw persoonlijk herstelplan dat aansluit op de huidige gezondheidssituatie?

Dan betaal je vandaag nog {!! $discountPrice !!} in plaats van {!! $regularPrice !!}. Vanaf morgen geldt weer de reguliere prijs.

Je kunt het vervolgtraject direct starten via de app.
@break
@endswitch

Groetjes,

Shelley
EquiApp
