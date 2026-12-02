<script>
    import { router } from '@inertiajs/svelte';
    import { formatDate } from '$lib/utils.js';

    let { evaluation = null } = $props();
    // The same calendar day as the PDF export, wherever the browser is.
    const day = time => formatDate(time, { timeZone: 'Europe/Amsterdam' });
    const label = outcome => outcome === 'follow_up' ? 'Vervolgtraject aanbevolen' : 'Paard is stabiel';
    let busy = $state(false);
    function confirm(outcome) {
        busy = true;
        router.post(`/admin/horses/${evaluation.horse_id}/evaluations/${evaluation.protocol_id}/advice`, { outcome },
            { preserveScroll: true, onFinish: () => (busy = false) });
    }
</script>

{#if evaluation}
    <section class="my-6 space-y-5 rounded-xl border bg-white p-6" aria-label="Evaluatie van de eigenaar">
        <div>
            <h2 class="text-xl font-semibold">{evaluation.schema_version === 1 ? 'Evaluatie van de eigenaar' : 'Gezondheidsevaluatie'}</h2>
            <p class="mt-1 text-sm text-muted-foreground">Ingediend op {day(evaluation.submitted_at)}. Laatst opgeslagen op {day(evaluation.updated_at)}.</p>
        </div>
        {#if evaluation.advice}
            {@const advice = evaluation.advice}
            {#if advice.acute}
                <div class="rounded-lg bg-red-50 p-4 text-sm text-red-900"><strong>Let op:</strong> de eigenaar meldt een acute klacht. Neem contact op voordat een vervolgprotocol start.</div>
            {/if}
            <div class="space-y-3 rounded-lg bg-emerald-50 p-4">
                <p class="text-sm">Berekend advies: <strong>{label(advice.computed)}</strong>
                    {#if advice.final}· Bevestigd: <strong>{label(advice.final)}</strong> op {day(advice.confirmed_at)}{/if}</p>
                <p class="text-sm text-muted-foreground">{advice.visible ? 'De eigenaar ziet dit advies in de app.' : 'De eigenaar ziet het advies pas nadat je het hebt bevestigd.'}</p>
                {#if advice.improvements}<p class="text-sm">{advice.improvements}</p>{/if}
                {#if advice.reasons?.length}<ul class="list-disc space-y-1 pl-5 text-sm">{#each advice.reasons as reason}<li>{reason}</li>{/each}</ul>{/if}
                <div class="flex flex-wrap gap-2">
                    <button type="button" disabled={busy} onclick={() => confirm('follow_up')} class="rounded-full border px-4 py-2 text-sm font-semibold {advice.final === 'follow_up' ? 'bg-primary text-primary-foreground' : ''}">Vervolgtraject aanbevolen</button>
                    <button type="button" disabled={busy} onclick={() => confirm('stable')} class="rounded-full border px-4 py-2 text-sm font-semibold {advice.final === 'stable' ? 'bg-primary text-primary-foreground' : ''}">Paard is stabiel</button>
                </div>
            </div>
        {/if}
        {#if evaluation.sections}
            {#each evaluation.sections as section}
                <div class="space-y-3 border-t pt-4">
                    <h3 class="text-lg font-semibold">{section.title}</h3>
                    {#if section.quote}<p class="rounded-lg bg-muted p-3 text-sm italic">Bij de start: “{section.quote}”{#if section.start} · ernst bij de start: {section.start}{/if}</p>{/if}
                    {#each section.items as item}
                        <div><p class="text-sm font-semibold">{item.label}</p><p class="whitespace-pre-wrap break-words text-sm leading-6">{item.value}</p>
                            {#if item.photos?.length}
                                <div class="mt-2 flex flex-wrap gap-2">
                                    {#each (evaluation.photos ?? []).filter(photo => item.photos.includes(photo.slot)) as photo (photo.url)}
                                        <a href={photo.url} target="_blank" rel="noopener noreferrer"><img src={photo.url} alt={photo.slot} class="h-28 w-40 rounded-lg object-cover" loading="lazy" /></a>
                                    {/each}
                                </div>
                            {/if}
                        </div>
                    {/each}
                </div>
            {/each}
        {:else}
            {#each Object.entries(evaluation.questions) as [key, question]}
                <div class="space-y-2 border-t pt-4">
                    <h3 class="font-semibold">{question}</h3>
                    <p class="whitespace-pre-wrap break-words text-sm leading-6">{evaluation.answers[key] || 'Niet ingevuld'}</p>
                </div>
            {/each}
        {/if}
    </section>
{/if}
