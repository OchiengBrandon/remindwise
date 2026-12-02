<?php

declare(strict_types=1);

namespace App\Domain\Settings\Enums;

/** Value types a definition can declare (spec 02 §2). Each has a caster and validation rules. */
enum SettingType: string
{
    case String = 'string';
    case Text = 'text';
    case Int = 'int';
    case Decimal = 'decimal';
    case Bool = 'bool';
    case Enum = 'enum';
    case MultiEnum = 'multi_enum';
    case Time = 'time';
    case TimeRange = 'time_range';
    case Weekdays = 'weekdays';
    case Duration = 'duration';
    case Date = 'date';
    case Json = 'json';
    case Color = 'color';
    case File = 'file';
    case Image = 'image';
    case Secret = 'secret';
    case Phone = 'phone';
    case Email = 'email';
    case Url = 'url';
    case Timezone = 'timezone';
    case Currency = 'currency';
    case Locale = 'locale';
    case Rrule = 'rrule';
    case Cron = 'cron';
    case KeywordList = 'keyword_list';
    case EntityRef = 'entity_ref';
    case TemplateRef = 'template_ref';
    case ProviderRef = 'provider_ref';
    case RoleRef = 'role_ref';
}
