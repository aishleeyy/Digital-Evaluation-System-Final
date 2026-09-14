<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('evaluation_questions', function (Blueprint $table) {
            $table->unsignedBigInteger('date_question_id')->nullable();
            $table->json('programs_by_date')->nullable();
        });
        Schema::table('evaluation_answers', function (Blueprint $table) {
            $table->text('other_text')->nullable();
            $table->text('remarks')->nullable();
        });
        Schema::table('evaluations', function (Blueprint $table) {
            $table->string('affiliation_other', 255)->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('evaluation_questions', fn (Blueprint $table) => $table->dropColumn(['date_question_id', 'programs_by_date']));
        Schema::table('evaluation_answers', fn (Blueprint $table) => $table->dropColumn(['other_text', 'remarks']));
        Schema::table('evaluations', fn (Blueprint $table) => $table->dropColumn('affiliation_other'));
    }
};
