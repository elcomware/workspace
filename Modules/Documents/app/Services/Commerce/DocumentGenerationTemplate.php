<?php

namespace Modules\Documents\Services\Commerce;

/** Closed set of real reviewed pure renderers; never resolve arbitrary executable class names. */
enum DocumentGenerationTemplate: string
{
    case Signature = SignatureRenderer::KEY;
    case Letterhead = LetterheadRenderer::KEY;

    public function version(): string
    {
        return match ($this) {
            self::Signature => SignatureRenderer::VERSION,
            self::Letterhead => LetterheadRenderer::VERSION,
        };
    }

    public function fingerprint(): string
    {
        return match ($this) {
            self::Signature => SignatureRenderer::TEMPLATE_FINGERPRINT,
            self::Letterhead => LetterheadRenderer::TEMPLATE_FINGERPRINT,
        };
    }

    public function configuration(): string
    {
        return match ($this) {
            self::Signature => 'documents-commerce.reviewed_signatures',
            self::Letterhead => 'documents-commerce.reviewed_letterheads',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Signature => 'HTML email signature',
            self::Letterhead => 'Printable A4 letterhead',
        };
    }

    public function digestDomain(): string
    {
        return match ($this) {
            self::Signature => 'elcomware-commerce-signature-payload-v1',
            self::Letterhead => 'elcomware-commerce-letterhead-payload-v1',
        };
    }

    public static function exact(string $key, string $version): ?self
    {
        $template = self::tryFrom($key);

        return $template !== null && $template->version() === $version ? $template : null;
    }

    /** @param array<string,mixed> $input */
    public function parse(#[\SensitiveParameter] array $input): ?GenerationFields
    {
        return match ($this) {
            self::Signature => SignatureFields::parse($input),
            self::Letterhead => LetterheadFields::parse($input),
        };
    }

    public function render(#[\SensitiveParameter] GenerationFields $fields): ?string
    {
        return match ($this) {
            self::Signature => $fields instanceof SignatureFields ? SignatureRenderer::render($fields) : null,
            self::Letterhead => $fields instanceof LetterheadFields ? LetterheadRenderer::render($fields) : null,
        };
    }
}
