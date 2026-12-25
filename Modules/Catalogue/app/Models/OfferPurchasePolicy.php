<?php

namespace Modules\Catalogue\Models;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $offer_id
 * @property int $actor_id
 * @property int|null $draft_id
 * @property string $status
 * @property PurchaseMode $mode
 * @property FulfilmentKind $fulfilment
 * @property string|null $publication_hash
 * @property array<string,mixed> $terms
 */
#[Fillable(['organization_id', 'offer_id', 'actor_id', 'draft_id', 'status', 'mode', 'fulfilment', 'publication_hash', 'terms'])]
final class OfferPurchasePolicy extends Model
{
    protected function casts(): array
    {
        return ['mode' => PurchaseMode::class, 'fulfilment' => FulfilmentKind::class, 'terms' => 'array'];
    }
}
