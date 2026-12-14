<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\View;

final readonly class DatatableViewMetadata
{
    /**
     * @param bool $readOnly a view the owner may load and make their default, but never rename, update or delete
     */
    public function __construct(
        private string $identifier,
        private string $name,
        private string $revision,
        private bool $default = false,
        private bool $readOnly = false,
    ) {
        $this->assertIdentifier($this->identifier, 'identifier');
        $this->assertName($this->name);
        $this->assertIdentifier($this->revision, 'revision');
    }

    public static function create(
        string $identifier,
        string $name,
        string $revision,
        bool $default = false,
        bool $readOnly = false,
    ): self {
        return new self(
            identifier: trim($identifier),
            name: trim($name),
            revision: trim($revision),
            default: $default,
            readOnly: $readOnly,
        );
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getRevision(): string
    {
        return $this->revision;
    }

    public function isDefault(): bool
    {
        return $this->default;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    public function with(
        ?string $name = null,
        ?string $revision = null,
        ?bool $default = null,
        ?bool $readOnly = null,
    ): self {
        return self::create(
            identifier: $this->identifier,
            name: $name ?? $this->name,
            revision: $revision ?? $this->revision,
            default: $default ?? $this->default,
            readOnly: $readOnly ?? $this->readOnly,
        );
    }

    /**
     * @return array{id: string, name: string, revision: string, default: bool, readOnly: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->identifier,
            'name' => $this->name,
            'revision' => $this->revision,
            'default' => $this->default,
            'readOnly' => $this->readOnly,
        ];
    }

    private function assertIdentifier(string $value, string $label): void
    {
        if ('' === $value || 255 < strlen($value) || 1 === preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new \InvalidArgumentException(sprintf('The datatable view %s must be a non-empty string of at most 255 characters without control characters.', $label));
        }
    }

    private function assertName(string $name): void
    {
        if ('' === $name || 120 < strlen($name) || 1 === preg_match('/[\x00-\x1F\x7F]/', $name)) {
            throw new \InvalidArgumentException('A datatable view name must be a non-empty string of at most 120 characters without control characters.');
        }
    }
}
