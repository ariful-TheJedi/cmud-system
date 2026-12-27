<?php

namespace App\Modules\Academy\Certificate\Enums;

enum CertificateTemplateType: string
{
    case Academic = 'academic';
    case Testimony = 'testimony';
    case Transcript = 'transcript';
    case Main = 'main';
    case Provisional = 'provisional';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function supportsDefault(): bool
    {
        return in_array($this, [self::Academic, self::Main], true);
    }

    /** Keep the legacy grouping internal for existing issuance and course-readiness workflows. */
    public function category(): string
    {
        return $this->supportsDefault() ? 'academic' : 'extended';
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}
