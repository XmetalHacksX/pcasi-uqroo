<?php

namespace App\Filament\Resources\Departments\Schemas;

use App\Support\FormValidationRules;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class DepartmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('name')->required()
                ),
            ]);
    }
}
