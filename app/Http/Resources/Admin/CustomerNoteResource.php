<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Admin\SuperAdminAccountNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A note on a customer, with who wrote it.
 *
 * @mixin SuperAdminAccountNote
 */
final class CustomerNoteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->getAttribute('body'),
            'author' => $this->author === null ? null : ['id' => $this->author->id, 'name' => $this->author->name, 'email' => $this->author->email],
            'created_at' => $this->created_at,
        ];
    }
}
