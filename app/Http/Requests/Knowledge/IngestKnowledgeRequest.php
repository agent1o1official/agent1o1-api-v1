<?php

declare(strict_types=1);

namespace App\Http\Requests\Knowledge;

use App\Models\Knowledge\DocumentEmbedding;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Validate a document added to the knowledge base, as text or a text file. */
final class IngestKnowledgeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Collection names appear in URLs, and the "artifacts:" prefix is kept for agents' exported files.
     *
     * @return array<string, array<int, ValidationRule|Closure|string>>
     */
    public function rules(): array
    {
        return [
            'private' => ['sometimes', 'boolean'],
            'text' => ['required_without:file', 'prohibits:file', 'nullable', 'string', 'max:200000'],
            'file' => ['bail', 'required_without:text', 'nullable', 'file', 'max:'.config()->integer('knowledge.max_upload_kilobytes'), function (string $attribute, mixed $value, Closure $fail): void {
                /** @var list<string> $allowed */
                $allowed = config()->array('knowledge.allowed_extensions');

                if ($value instanceof UploadedFile && ! in_array(strtolower($value->getClientOriginalExtension()), $allowed, true)) {
                    $fail('The file must be one of: '.implode(', ', $allowed).'. Convert PDF and Office files to plain text or Markdown first.');
                }
            }],
            'source' => ['nullable', 'string', 'max:255'],
            'collection' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:-]*$/', 'not_regex:/^'.preg_quote(DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX, '/').'/i'],
            'metadata' => ['nullable', 'array', 'max:50'],
        ];
    }

    /**
     * Get the extra details stored with the document.
     *
     * @return ?array<string, mixed>
     */
    public function metadata(): ?array
    {
        $metadata = array_filter($this->array('metadata'), is_string(...), ARRAY_FILTER_USE_KEY);

        return $metadata === [] ? null : $metadata;
    }

    /** Get the text to add, from the field or the file. */
    public function text(): string
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : $this->string('text')->toString();
    }

    /** Get the document's name: the one given, else the file's. */
    public function source(): ?string
    {
        $file = $this->file('file');

        return $this->filled('source') ? $this->string('source')->toString() : ($file instanceof UploadedFile ? mb_substr($file->getClientOriginalName(), 0, 255) : null);
    }
}
