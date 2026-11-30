<?php

use App\Models\Legal\SalesCompliance\SalesComplianceAnswer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_compliance_attachments', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
        });
        SalesComplianceAnswer::whereNull('question_snapshot')->with('question')->chunkById(250, function ($answers) {
            foreach ($answers as $answer) {
                if ($answer->question) {
                    $answer->timestamps = false;
                    $answer->update(['question_snapshot' => $answer->question->only([
                        'section', 'text_id', 'text_en', 'type', 'options', 'sort_order',
                    ])]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_compliance_attachments', fn (Blueprint $table) => $table->dropUnique(['legacy_id']));
        Schema::table('sales_compliance_attachments', fn (Blueprint $table) => $table->dropColumn('legacy_id'));
    }
};
