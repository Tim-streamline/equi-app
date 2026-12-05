<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlusPage extends Model
{
    public const PAGE_ID = '7f3098ab-d3de-440e-a6a4-ec9a482172c4';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected function casts(): array { return ['content' => 'array']; }

    /**
     * The fields of `content`. The texts themselves live only in the database: the migration
     * 2026_11_29_000001_store_protocol_page_content_in_database wrote the page, and the admin edits it.
     */
    public const TEXT_FIELDS = ['homeTitle', 'homeBody', 'homeButton', 'pageTitle', 'heroLabel', 'heroTitle', 'heroBody', 'price', 'period',
        'pricePeriod', 'heroButton', 'stepsTitle', 'stepsButton', 'guideTitle', 'guideBody', 'guideSignature', 'reviewsTitle', 'priceButton',
        'priceNote', 'closingLabel', 'closingTitle', 'closingBody', 'closingButton', 'confirmationTitle', 'confirmationPlan',
        'confirmationProtocol', 'confirmationButton', 'welcomeTitle', 'welcomeBody', 'memberFaqTitle', 'memberFaqBody'];

    /** Lists of items, with the fields of each item. */
    public const LIST_FIELDS = ['steps' => ['title', 'body'], 'reviews' => ['title', 'quote', 'name'], 'faqs' => ['question', 'answer'], 'memberFaqs' => ['question', 'answer']];

    /** Every key of `content`: the texts, the lists, the benefits, whether the reviews are examples and the FAQ video title. */
    public static function fields(): array
    {
        return [...self::TEXT_FIELDS, ...array_keys(self::LIST_FIELDS), 'benefits', 'reviewsAreExamples', 'memberFaqVideoTitle'];
    }

    public static function current(): self
    {
        return static::findOrFail(self::PAGE_ID);
    }

    public function payload(): array
    {
        $heroVersion = substr(hash('sha256', $this->hero_path ?? 'bundled-v1'), 0, 16);
        $portraitVersion = substr(hash('sha256', $this->portrait_path ?? ''), 0, 16);
        $priceCents = (int) ($this->protocol_price_cents ?? 14700);
        $content = array_replace($this->content, ['price' => '€ '.number_format($priceCents / 100, $priceCents % 100 === 0 ? 0 : 2, ',', '.')]);
        return ['protocolPriceCents' => $priceCents,
            'content' => $content,
            'memberFaqVideo' => static::libraryItemTitled($content['memberFaqVideoTitle'] ?? null),
            'heroImageUrl' => '/api/protocol-page/images/hero?v='.$heroVersion,
            'portraitImageUrl' => $this->portrait_path ? '/api/protocol-page/images/portrait?v='.$portraitVersion : null];
    }

    /** The FAQ video is found by its library title, so the editor can swap it without a developer. */
    private static function libraryItemTitled(?string $title): ?array
    {
        $title = mb_strtolower(trim((string) $title));
        $item = $title === '' ? null : LibraryItem::query()
            ->whereRaw('lower(trim(title)) = ?', [$title])
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->orderByDesc('published_at')->first(['id', 'format', 'title']);

        return $item ? ['id' => $item->id, 'format' => $item->format, 'title' => $item->title] : null;
    }
}
