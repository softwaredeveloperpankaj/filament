<?php

namespace App\Filament\Exports;

use App\Models\FormTemplate;
use App\Models\Student;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class StudentExporter extends Exporter
{
    protected static ?string $model = Student::class;

    public static function getColumns(): array
    {
        $columns = [
            ExportColumn::make('academic_year'),
            ExportColumn::make('admission_date'),
            ExportColumn::make('status'),
        ];

        $formDataKeys = static::getFormDataKeysFromTemplate();

        foreach ($formDataKeys as $key) {
            // Skip fields that duplicate the fixed columns above
            if (in_array($key, ['academic_year', 'admission_date', 'status'])) {
                continue;
            }

            $columns[] = ExportColumn::make($key)
                ->label(ucfirst(str_replace('_', ' ', $key)))
                ->getStateUsing(fn (Student $record) => $record->form_data[$key] ?? null);
        }

        return $columns;
    }

    protected static function getFormDataKeysFromTemplate(): array
    {
        $formTemplate = FormTemplate::query()
            ->with('activeVersion')
            ->first();

        if (! $formTemplate || ! $formTemplate->activeVersion) {
            return [];
        }

        $schemaRaw = $formTemplate->activeVersion->schema_json;
        if (is_string($schemaRaw)) {
            $schemaRaw = json_decode($schemaRaw, true) ?? [];
        }

        $schema = $schemaRaw['schema'] ?? $schemaRaw;

        $keys = [];

        foreach ($schema as $section) {
            foreach (($section['fields'] ?? []) as $field) {
                if (! ($field['is_active'] ?? false)) {
                    continue;
                }

                $fieldKey = $field['field_key'] ?? null;
                if ($fieldKey) {
                    $keys[] = $fieldKey;
                }
            }
        }

        return $keys;
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your student export has completed and ' . Number::format($export->successful_rows) . ' ' . str('row')->plural($export->successful_rows) . ' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('row')->plural($failedRowsCount) . ' failed to export.';
        }

        return $body;
    }
}
