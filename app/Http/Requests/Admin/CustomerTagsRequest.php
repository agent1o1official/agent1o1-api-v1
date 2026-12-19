<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\Admin\Customers\CustomerAnnotations;
use App\Services\Integrations\Nodes\Cast;
use Override;

/** Validate a customer's whole set of tags. */
final class CustomerTagsRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return ['tags' => ['present', 'array', 'max:'.CustomerAnnotations::MAX_TAGS], 'tags.*' => ['string', 'max:24', 'regex:/^[\pL\pN ._-]+$/u']];
    }

    /**
     * Get the tags given.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return Cast::strings($this->array('tags'));
    }
}
