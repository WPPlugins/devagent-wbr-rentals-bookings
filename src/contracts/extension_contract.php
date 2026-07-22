<?php

declare(strict_types=1);

namespace Devawbrentbk\RentalsBookings\Contracts;

if (! defined('ABSPATH')) {
    exit;
}

final class ExtensionContract
{
    /**
     * Public contract for entries returned through devawbrentbk_extensions.
     *
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'filter' => 'devawbrentbk_extensions',
            'required_fields' => [
                'id' => 'non-empty registry identifier',
                'slug' => 'sanitized plugin slug',
                'name' => 'plain-text display name',
                'version' => 'plain-text version',
            ],
            'optional_fields' => [
                'plugin_file' => 'relative plugin basename',
                'requires_base' => 'minimum DevAgent WBR version',
                'description' => 'plain-text description',
                'status' => 'active|inactive|incompatible|error',
                'manage_url' => 'administrative URL',
                'documentation_url' => 'documentation URL',
                'support_url' => 'support URL',
            ],
            'defaults' => [
                'plugin_file' => '',
                'requires_base' => '',
                'description' => '',
                'status' => 'active',
                'manage_url' => '',
                'documentation_url' => '',
                'support_url' => '',
            ],
            'invalid_manifest_behavior' => 'Incomplete or invalid entries are ignored without interrupting the base plugin.',
        ];
    }
}
