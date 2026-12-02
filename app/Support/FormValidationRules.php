<?php

namespace App\Support;

use App\Models\DynamicFormField;
use Closure;
use Filament\Forms\Components\DatePicker;

class FormValidationRules
{
    public const RULE_NONE = 'none';
    public const RULE_LETTERS_SPACES = 'letters_spaces';
    public const RULE_ALPHANUMERIC_PUNCTUATION = 'alphanumeric_punctuation';
    public const RULE_DIGITS_ONLY = 'digits_only';
    public const RULE_NO_FUTURE_DATE = 'no_future_date';

    public const PATTERN_LETTERS_SPACES = '/^[\p{L}\s.\'-]+$/u';
    public const PATTERN_ALPHANUMERIC_PUNCTUATION = '/^[\p{L}\p{N}\s.,;:¿?¡!()"\'\/\-–—@#%&°+\r\n]+$/u';
    public const PATTERN_DIGITS_ONLY = '/^[0-9]+$/';
    public const PATTERN_CODE = '/^[A-Za-z0-9_-]+$/';

    /**
     * Opciones disponibles para configurar en el panel de Formularios Dinámicos.
     */
    public static function characterRuleOptions(): array
    {
        return [
            self::RULE_NONE => 'Sin restricción de caracteres',
            self::RULE_LETTERS_SPACES => 'Solo letras, espacios, puntos y guiones (Nombres)',
            self::RULE_ALPHANUMERIC_PUNCTUATION => 'Letras, números y puntuación estándar (Descripciones/Detalles)',
            self::RULE_DIGITS_ONLY => 'Solo números (0-9)',
            self::RULE_NO_FUTURE_DATE => 'No permitir fechas futuras (Solo campos de fecha)',
        ];
    }

    /**
     * Definición de patrones regex y mensajes de error por regla.
     *
     * @return array{pattern: string, message: string}|null
     */
    public static function regexDefinition(?string $rule): ?array
    {
        return match ($rule) {
            self::RULE_LETTERS_SPACES => [
                'pattern' => self::PATTERN_LETTERS_SPACES,
                'message' => 'Este campo solo permite letras, espacios, puntos, apóstrofes y guiones.',
            ],
            self::RULE_ALPHANUMERIC_PUNCTUATION => [
                'pattern' => self::PATTERN_ALPHANUMERIC_PUNCTUATION,
                'message' => 'Este campo contiene caracteres no permitidos. Usa solo letras, números y puntuación estándar.',
            ],
            self::RULE_DIGITS_ONLY => [
                'pattern' => self::PATTERN_DIGITS_ONLY,
                'message' => 'Este campo solo permite números.',
            ],
            default => null,
        };
    }

    /**
     * Aplica validación estándar de nombre/texto corto en formularios de catálogos y usuarios.
     */
    public static function applyCatalogTextValidation(mixed $component, int $min = 2, int $max = 255, string $rule = self::RULE_ALPHANUMERIC_PUNCTUATION): mixed
    {
        $component->minLength($min)->maxLength($max);

        $regexDef = self::regexDefinition($rule);
        if ($regexDef) {
            $component->regex($regexDef['pattern'])->validationMessages([
                'regex' => $regexDef['message'],
            ]);
        }

        return $component;
    }

    /**
     * Aplica las reglas de validación configuradas en DynamicFormField al componente de Filament.
     */
    public static function applyToComponent(mixed $component, DynamicFormField $field): void
    {
        $rules = $field->validation_rules ?? [];
        if (!is_array($rules)) {
            $rules = [];
        }

        $isText = in_array($field->type, ['text', 'textarea'], true);
        $minLength = isset($rules['min_length']) && is_numeric($rules['min_length']) ? (int) $rules['min_length'] : null;
        $maxLength = isset($rules['max_length']) && is_numeric($rules['max_length']) ? (int) $rules['max_length'] : null;
        $minWords = isset($rules['min_words']) && is_numeric($rules['min_words']) ? (int) $rules['min_words'] : null;
        $characterRule = $rules['character_rule'] ?? null;

        if ($isText) {
            if ($minLength && $minLength > 0 && method_exists($component, 'minLength')) {
                $component->minLength($minLength);
            }

            if ($maxLength && $maxLength > 0 && method_exists($component, 'maxLength')) {
                $component->maxLength($maxLength);
            }

            // Evita que un campo de texto obligatorio o con mínimo pase enviando solo espacios en blanco
            if (($field->is_required || ($minLength && $minLength > 0)) && method_exists($component, 'rule')) {
                $component->rule(static function (): Closure {
                    return static function (string $attribute, mixed $value, Closure $fail): void {
                        if (is_string($value) && $value !== '' && trim($value) === '') {
                            $fail('Este campo no puede contener únicamente espacios en blanco.');
                        }
                    };
                });
            }

            if ($minWords && $minWords > 0 && method_exists($component, 'rule')) {
                $component->rule(static function () use ($minWords): Closure {
                    return static function (string $attribute, mixed $value, Closure $fail) use ($minWords): void {
                        if (!is_string($value) || trim($value) === '') {
                            return;
                        }
                        $words = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
                        if (count($words) < $minWords) {
                            $fail("Debe escribir al menos {$minWords} palabras.");
                        }
                    };
                });
            }

            $regexDef = self::regexDefinition($characterRule);
            if ($regexDef && method_exists($component, 'regex')) {
                $component->regex($regexDef['pattern']);
                if (method_exists($component, 'validationMessages')) {
                    $component->validationMessages([
                        'regex' => $regexDef['message'],
                    ]);
                }
            }

            $limitHints = array_filter([
                $minLength ? "Mínimo {$minLength} caracteres" : null,
                $maxLength ? "Máximo {$maxLength} caracteres" : null,
                $minWords ? "Mínimo {$minWords} palabras" : null,
            ]);

            if (!empty($limitHints) && method_exists($component, 'helperText')) {
                $limitsText = implode(' · ', $limitHints);
                $combined = $field->helper_text
                    ? "{$field->helper_text} ({$limitsText})"
                    : $limitsText;
                $component->helperText($combined);
            }
        }

        if ($component instanceof DatePicker && $characterRule === self::RULE_NO_FUTURE_DATE) {
            $component->maxDate(now()->endOfDay());
        }
    }
}
