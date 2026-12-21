<?php

namespace App\Modules\Platforms;

use InvalidArgumentException;

final class PlatformRegistry
{
    /** @var array<string, PlatformContract> */
    private array $adapters;

    public function __construct(
        LinkedInPlatformAdapter $linkedin,
        XPlatformAdapter $x,
        InstagramPlatformAdapter $instagram,
        FacebookPlatformAdapter $facebook,
    ) {
        $this->adapters = [
            $linkedin->id() => $linkedin,
            $x->id() => $x,
            $instagram->id() => $instagram,
            $facebook->id() => $facebook,
        ];
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->adapters);
    }

    public function isSupported(string $id): bool
    {
        return array_key_exists($id, $this->adapters);
    }

    public function get(string $id): PlatformContract
    {
        if (! isset($this->adapters[$id])) {
            throw new InvalidArgumentException("Unsupported platform: {$id}");
        }

        return $this->adapters[$id];
    }

    /** @return list<array<string, mixed>> */
    public function overview(int $ownerId): array
    {
        $items = [];
        foreach ($this->adapters as $adapter) {
            $items[] = [
                'id' => $adapter->id(),
                'label' => $adapter->label(),
                'max_characters' => $adapter->maxCharacters(),
                'official_api_summary' => $adapter->officialApiSummary(),
                'compliance_note' => $adapter->complianceNote(),
                'capabilities' => $adapter->capabilities($ownerId),
            ];
        }

        return $items;
    }
}
