<?php

use App\Services\LegacyPivotConstraintService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Schließt die verbleibenden Unique- und Fremdschlüssellücken der Legacy-Pivots.
     */
    public function up(): void
    {
        $report = app(LegacyPivotConstraintService::class)->applyRemaining();
        Log::info('Legacy-Schema-Härtung abgeschlossen', $report);
    }

    /**
     * Entfernt die von dieser Migration ergänzten Constraints wieder.
     */
    public function down(): void
    {
        app(LegacyPivotConstraintService::class)->rollbackRemaining();
    }
};
