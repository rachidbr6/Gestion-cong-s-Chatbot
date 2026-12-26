<?php

declare(strict_types=1);

namespace Conges\Assistant;

/**
 * Réponse de l'assistant, rendue côté navigateur sans HTML venu du serveur :
 * des paragraphes, une liste de faits (libellé, valeur), des suggestions
 * cliquables et, au besoin, un lien vers l'écran concerné.
 */
final class Reply
{
    /**
     * @param list<string> $paragraphs
     * @param list<array{0: string, 1: string}> $facts
     * @param list<array{label: string, intent?: string, question?: string}> $chips
     * @param array{label: string, href: string}|null $link
     */
    public function __construct(
        public readonly string $intent,
        public readonly string $decision,
        public readonly array $paragraphs,
        public readonly array $facts = [],
        public readonly array $chips = [],
        public readonly ?array $link = null,
        public readonly ?string $source = null,
    ) {
    }

    /** @param array{label: string, intent?: string, question?: string} $chip */
    public function withChip(array $chip): self
    {
        foreach ($this->chips as $existing) {
            if (($existing['intent'] ?? null) === ($chip['intent'] ?? null) && ($existing['question'] ?? null) === ($chip['question'] ?? null)) {
                return $this;
            }
        }

        return new self($this->intent, $this->decision, $this->paragraphs, $this->facts, [...$this->chips, $chip], $this->link, $this->source);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'intent' => $this->intent,
            'decision' => $this->decision,
            'paragraphs' => $this->paragraphs,
            'facts' => array_map(static fn (array $f): array => ['label' => $f[0], 'value' => $f[1]], $this->facts),
            'chips' => $this->chips,
            'link' => $this->link,
            'source' => $this->source,
        ];
    }
}
