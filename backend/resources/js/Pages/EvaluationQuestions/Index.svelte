<script>
    import AdminLayout from '../../Layouts/AdminLayout.svelte';
    import PageHeader from '$lib/components/PageHeader.svelte';
    import Field from '$lib/components/Field.svelte';
    import EvaluationQuestionEditor from '$lib/components/EvaluationQuestionEditor.svelte';
    import { Button, Input, Textarea } from '$lib/components/ui';
    import { useForm } from '@inertiajs/svelte';
    let { questions, settings, offer } = $props();
    // A copy to edit; lists are edited per row.
    const offerForm = useForm({ offer: structuredClone(offer) });
    const texts = [
        ['heroEyebrow', 'Label boven de kop'], ['heroTitle', 'Kop'], ['heroLead', 'Eerste zin (vetgedrukt)', true], ['heroBody', 'Introductie (een witregel begint een nieuwe alinea)', true],
        ['achievedTitle', 'Kop "wat jullie al hebben bereikt"'], ['workTitle', 'Kop "waar we nog aan werken"'],
        ['includesTitle', 'Kop "wat je krijgt"'], ['priceLabel', 'Label boven de prijs'], ['priceNote', 'Tekst onder de prijs'],
        ['stepsTitle', 'Kop van de stappen'], ['faqTitle', 'Kop van de veelgestelde vragen'], ['button', 'Knoptekst'],
        ['unavailable', 'Melding bij de knop zolang betalen nog niet kan', true],
    ];
    // The server sorts by order, so the last question has the highest.
    const nextOrder = () => (questions.at(-1)?.order ?? -1) + 1;
    const form = useForm({ label: '', order: nextOrder() });
    const settingsForm = useForm({ ...settings });
    let showLegacy = $state(false);
</script>

<AdminLayout title="Gezondheidsevaluatie">
    <PageHeader title="Gezondheidsevaluatie" description="Instellingen voor de evaluatie twee weken voor het einde van een EquiBoost traject."/>
    <form class="mb-8 max-w-3xl space-y-4 rounded-xl border bg-card p-5" onsubmit={event => { event.preventDefault(); $settingsForm.put('/admin/evaluation-questions/settings', { preserveScroll: true }); }}>
        <h2 class="font-semibold">Advies</h2>
        <label class="flex items-start gap-3 text-sm">
            <input type="checkbox" class="mt-1" bind:checked={$settingsForm.auto_advice}/>
            <span><strong>Advies automatisch tonen</strong><br><span class="text-muted-foreground">Deze instelling is voor de testfase. Schakel dit uit om nieuwe adviezen eerst zelf te bevestigen. Adviezen die al zichtbaar zijn, blijven zichtbaar.</span></span>
        </label>
        <Field label="Vervolgtraject aanbevolen vanaf ernst (0–10)" error={$settingsForm.errors.severity_threshold} hint="Scoort een klacht nu dit cijfer of hoger, dan wordt een vervolgtraject aanbevolen. Lager telt als stabiel.">
            <Input type="number" min="1" max="10" bind:value={$settingsForm.severity_threshold}/>
        </Field>
        <label class="flex items-start gap-3 text-sm">
            <input type="checkbox" class="mt-1" bind:checked={$settingsForm.discount_mails}/>
            <span><strong>Kortingsmails versturen</strong><br><span class="text-muted-foreground">Zet dit pas aan als verlengen en betalen in de app werkt.</span></span>
        </label>
        <Button type="submit" disabled={$settingsForm.processing}>Instellingen opslaan</Button>
    </form>
    <form class="mb-8 max-w-3xl space-y-4 rounded-xl border bg-card p-5" onsubmit={event => { event.preventDefault(); $offerForm.put('/admin/evaluation-questions/offer', { preserveScroll: true }); }}>
        <h2 class="font-semibold">Teksten vervolgaanbod</h2>
        <p class="text-sm text-muted-foreground">De pagina die de eigenaar ziet na het advies "Vervolgtraject aanbevolen", tot en met de laatste kortingsdag. Gebruik [paard] voor de naam van het paard en [korting] voor het kortingspercentage. Een leeg veld gebruikt de standaardtekst.</p>
        {#each texts as [key, label, long]}
            <Field {label} error={$offerForm.errors[`offer.${key}`]}>
                {#if long}<Textarea rows="3" bind:value={$offerForm.offer[key]}/>{:else}<Input bind:value={$offerForm.offer[key]}/>{/if}
            </Field>
        {/each}
        <div class="space-y-2">
            <p class="text-sm font-medium">Wat je krijgt</p>
            {#each $offerForm.offer.includes as _, i}
                <div class="flex gap-2"><Textarea rows="2" bind:value={$offerForm.offer.includes[i]}/><button type="button" class="text-sm text-destructive" onclick={() => $offerForm.offer.includes = $offerForm.offer.includes.filter((_, j) => j !== i)}>Verwijder</button></div>
            {/each}
            <button type="button" class="text-sm font-semibold text-primary" onclick={() => $offerForm.offer.includes = [...$offerForm.offer.includes, '']}>+ Punt toevoegen</button>
        </div>
        <div class="space-y-2">
            <p class="text-sm font-medium">Stappen</p>
            {#each $offerForm.offer.steps as _, i}
                <div class="space-y-2 rounded-lg border p-3">
                    <Input bind:value={$offerForm.offer.steps[i].title} placeholder="Titel"/>
                    <Textarea rows="2" bind:value={$offerForm.offer.steps[i].body} placeholder="Tekst"/>
                    <button type="button" class="text-sm text-destructive" onclick={() => $offerForm.offer.steps = $offerForm.offer.steps.filter((_, j) => j !== i)}>Verwijder stap</button>
                </div>
            {/each}
            <button type="button" class="text-sm font-semibold text-primary" onclick={() => $offerForm.offer.steps = [...$offerForm.offer.steps, { title: '', body: '' }]}>+ Stap toevoegen</button>
        </div>
        <div class="space-y-2">
            <p class="text-sm font-medium">Veelgestelde vragen</p>
            {#each $offerForm.offer.faqs as _, i}
                <div class="space-y-2 rounded-lg border p-3">
                    <Input bind:value={$offerForm.offer.faqs[i].question} placeholder="Vraag"/>
                    <Textarea rows="3" bind:value={$offerForm.offer.faqs[i].answer} placeholder="Antwoord"/>
                    <button type="button" class="text-sm text-destructive" onclick={() => $offerForm.offer.faqs = $offerForm.offer.faqs.filter((_, j) => j !== i)}>Verwijder vraag</button>
                </div>
            {/each}
            <button type="button" class="text-sm font-semibold text-primary" onclick={() => $offerForm.offer.faqs = [...$offerForm.offer.faqs, { question: '', answer: '' }]}>+ Vraag toevoegen</button>
        </div>
        <Button type="submit" disabled={$offerForm.processing}>Teksten opslaan</Button>
    </form>
    <div class="max-w-3xl">
        <p class="mb-3 text-sm leading-6 text-muted-foreground">De vragen van de gezondheidsevaluatie liggen vast en worden per paard aangevuld met de klachten uit de intake. De open vragen hieronder gelden alleen voor evaluaties die met de eerdere versie zijn begonnen.</p>
        <button type="button" class="mb-4 text-sm font-semibold text-primary" onclick={() => (showLegacy = !showLegacy)}>{showLegacy ? 'Verberg' : 'Toon'} de vragen van de eerdere versie</button>
    </div>
    {#if showLegacy}
    <div class="max-w-3xl space-y-4">
        {#each questions as question (question.id)}<EvaluationQuestionEditor {question}/>{/each}
        <form class="space-y-4 rounded-xl border bg-card p-5" onsubmit={event => { event.preventDefault(); $form.post('/admin/evaluation-questions', { preserveScroll: true, onSuccess: () => { $form.reset('label'); $form.order = nextOrder(); } }); }}>
            <h2 class="font-semibold">Nieuwe evaluatievraag</h2>
            <Field label="Vraag" error={$form.errors.label}><Textarea rows="3" bind:value={$form.label}/></Field>
            <Field label="Volgorde" error={$form.errors.order}><Input type="number" min="0" bind:value={$form.order}/></Field>
            <Button type="submit" disabled={$form.processing}>Vraag toevoegen</Button>
        </form>
    </div>
    {/if}
</AdminLayout>
