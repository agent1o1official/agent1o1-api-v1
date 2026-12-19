<?php

declare(strict_types=1);

namespace App\Contracts\Knowledge;

use App\Data\Knowledge\KnowledgeBatch;
use App\Models\Knowledge\KnowledgeSource;
use Illuminate\Contracts\Validation\ValidationRule;

/** Read the documents of one kind of knowledge source. */
interface KnowledgeReader
{
    /**
     * Get the validation rules for the source's settings, keyed config.*.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function configRules(): array;

    /** Read up to a number of documents changed since the source's cursor. */
    public function read(KnowledgeSource $source, int $limit): KnowledgeBatch;
}
