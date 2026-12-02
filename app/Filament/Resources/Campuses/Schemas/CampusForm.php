<?php

namespace App\Filament\Resources\Campuses\Schemas;

use App\Support\FormValidationRules;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CampusForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('name')->required()->unique(ignoreRecord: true)
                ),
            ]);
    }
}
