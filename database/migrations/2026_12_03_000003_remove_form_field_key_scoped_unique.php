<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexName = 'form_fields_form_section_id_field_key_unique';

        $exists = DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'form_fields')
            ->where('index_name', $indexName)
            ->exists();

        if ($exists) {
            Schema::table('form_fields', function (Blueprint $table) use ($indexName) {
                $table->dropUnique($indexName);
            });
        }
    }

    public function down(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->unique(['form_section_id', 'field_key'], 'form_fields_form_section_id_field_key_unique');
        });
    }
};