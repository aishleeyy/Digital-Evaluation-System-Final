<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Decision (see req #15 audit):
     *   - `logo_url`  = canonical field for the booth's uploaded logo/icon. Already existed; keep it
     *                   as the single source of truth for "the image admin uploaded for this booth".
     *   - `image_url` = optional larger booth photo (distinct asset, not always present). Added here
     *                   because the frontend Bingo card / booth detail views already reference
     *                   `image_url` in some places while the backend never defined or returned it.
     *   Backend now always returns BOTH keys from every booth endpoint (see BoothController /
     *   BingoCardController), with `image_url` falling back to `logo_url` when no distinct photo was
     *   uploaded, so no frontend view is ever left with an undefined field.
     */
    public function up(): void
    {
        Schema::table('booths', function (Blueprint $table) {
            $table->string('image_url')->nullable()->after('logo_url');
            $table->index('category');
            $table->index('zone');
        });
    }

    public function down(): void
    {
        Schema::table('booths', function (Blueprint $table) {
            $table->dropColumn('image_url');
            $table->dropIndex(['category']);
            $table->dropIndex(['zone']);
        });
    }
};
