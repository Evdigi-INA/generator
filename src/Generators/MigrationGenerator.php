<?php

namespace EvdigiIna\Generator\Generators;

use EvdigiIna\Generator\Enums\ActionForeign;
use InvalidArgumentException;

class MigrationGenerator
{
    /**
     * Generate a migration file.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): string
    {
        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $tableNamePluralLowercase = GeneratorUtils::pluralSnakeCase($model);

        $setFields = '';
        $totalFields = count($request['fields']);

        foreach ($request['fields'] as $i => $field) {
            $columnType = $request['column_types'][$i] ?? 'string';

            if (! in_array($columnType, GeneratorUtils::columnTypes(), true)) {
                throw new InvalidArgumentException("Unsupported column type: {$columnType}");
            }

            $fieldName = var_export(str()->snake($field), true);

            /**
             * will generate something like:
             * $table->string('name
             */
            $setFields .= '$table->'.$columnType.'('.$fieldName;

            /**
             * will generate something like:
             * $table->string('name
             */
            if ($columnType == 'enum') {
                $options = explode('|', (string) ($request['select_options'][$i] ?? ''));

                $enum = '['.implode(', ', array_map(
                    fn (string $option): string => var_export($option, true),
                    $options
                )).']';

                /**
                 * will generate something like:
                 * $table->string('name', ['water', 'fire']
                 */
                $setFields .= ', '.$enum;
            }

            $maxLength = $request['max_lengths'][$i] ?? null;
            $inputType = $request['input_types'][$i] ?? null;

            /**
             * Only string and char accept a length; decimal/double/float would read
             * it as precision and date types cannot take one at all.
             */
            if ($maxLength !== null && $maxLength !== '' && $maxLength >= 0
                && in_array($columnType, ['string', 'char'], true)
                && $inputType !== 'range'
            ) {
                $setFields .= ', '.(int) $maxLength;
            }

            $setFields .= ')';

            if (($request['requireds'][$i] ?? null) != 'yes') {
                // A foreign key with onDelete=null gets its ->nullable() from the
                // FK block below, so skip it here to avoid a duplicate.
                $isNullableForeign = $columnType == 'foreignId'
                    && (int) ($request['on_delete_foreign'][$i] ?? null) === ActionForeign::NULL->value;

                if (! $isNullableForeign) {
                    /**
                     * will generate something like:
                     * $table->string('name', 30)->nullable() or $table->string('name')->nullable()
                     */
                    $setFields .= '->nullable()';
                }
            }

            $defaultValue = $request['default_values'][$i] ?? null;

            if ($defaultValue !== null && $defaultValue !== '') {
                /**
                 * will generate something like:
                 * $table->string('name', 30)->default('value') or $table->string('name')->default('value')
                 */
                $exportedDefaultValue = var_export((string) $defaultValue, true);

                if ($request['input_types'][$i] == 'month') {
                    $exportedDefaultValue = "\Carbon\Carbon::createFromFormat('Y-m', ".$exportedDefaultValue.')';
                }

                $setFields .= '->default('.$exportedDefaultValue.')';
            }

            if ($request['input_types'][$i] === 'email' || ! empty($request['uniques'][$i])) {
                /**
                 * will generate something like:
                 * ->unique()
                 */
                $setFields .= '->unique()';
            }

            $indexKind = $request['indexes'][$i] ?? null;

            if ($indexKind === 'index') {
                $setFields .= '->index()';
            } elseif ($indexKind === 'fulltext' && in_array($columnType, ['string', 'text', 'char', 'tinyText', 'mediumText', 'longText'], true)) {
                $setFields .= '->fullText()';
            }

            $constrainName = '';
            $onUpdateForeign = $request['on_update_foreign'][$i] ?? null;
            $onDeleteForeign = $request['on_delete_foreign'][$i] ?? null;

            if ($columnType == 'foreignId') {
                // remove path or '/' if exists
                $constrainName = GeneratorUtils::relatedTableName(constrain: $request['constrains'][$i] ?? null)
                    ?? GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($request['constrains'][$i] ?? ''));

                // a nullable foreign key must declare ->nullable() wherever it is positioned
                if ((int) $onDeleteForeign === ActionForeign::NULL->value) {
                    $setFields .= '->nullable()';
                }
            }

            if ($i + 1 != $totalFields) {
                switch ($columnType) {
                    case 'foreignId':
                        $setFields .= '->constrained('.var_export($constrainName, true).')';

                        $setFields .= match ((int) $onUpdateForeign) {
                            ActionForeign::CASCADE->value => '->cascadeOnUpdate()',
                            ActionForeign::RESTRICT->value => '->restrictOnUpdate()',
                            default => '',
                        };

                        $setFields .= match ((int) $onDeleteForeign) {
                            ActionForeign::CASCADE->value => "->cascadeOnDelete();\n\t\t\t",
                            ActionForeign::RESTRICT->value => "->restrictOnDelete();\n\t\t\t",
                            ActionForeign::NULL->value => "->nullOnDelete();\n\t\t\t",
                            default => ";\n\t\t\t",
                        };
                        break;

                    default:
                        $setFields .= ";\n\t\t\t";
                        break;
                }
            } else {
                switch ($columnType) {
                    case 'foreignId':
                        $setFields .= '->constrained('.var_export($constrainName, true).')';

                        $setFields .= match ((int) $onUpdateForeign) {
                            ActionForeign::CASCADE->value => '->cascadeOnUpdate()',
                            ActionForeign::RESTRICT->value => '->restrictOnUpdate()',
                            default => '',
                        };

                        $setFields .= match ((int) $onDeleteForeign) {
                            ActionForeign::CASCADE->value => '->cascadeOnDelete();',
                            ActionForeign::RESTRICT->value => '->restrictOnDelete();',
                            ActionForeign::NULL->value => '->nullOnDelete();',
                            default => ';',
                        };
                        break;

                    default:
                        $setFields .= ';';
                        break;
                }
            }
        }

        $template = GeneratorUtils::replaceStub(replaces: [
            'tableNamePluralLowercase' => $tableNamePluralLowercase,
            'fields' => $setFields,
            'softDeleteColumn' => ! empty($request['soft_delete'])
                ? '$table->softDeletes();'
                : '',
        ], stubName: 'migration');

        $migrationName = $this->uniqueMigrationName($tableNamePluralLowercase);
        $migrationPath = database_path("/migrations/$migrationName");

        file_put_contents(filename: $migrationPath, data: $template);

        return $migrationPath;
    }

    /**
     * Two modules generated within the same second would share a filename and the
     * second migration would silently replace the first.
     */
    protected function uniqueMigrationName(string $table): string
    {
        $timestamp = now()->format('Y_m_d_His');
        $name = "{$timestamp}_create_{$table}_table.php";

        for ($suffix = 1; file_exists(database_path("/migrations/$name")); $suffix++) {
            $name = "{$timestamp}_create_{$table}_table_{$suffix}.php";
        }

        return $name;
    }
}
