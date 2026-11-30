<?php

use App\Models\Attendance\AttendanceRecord;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('attendance_records', 'import_metadata')) {
            Schema::table('attendance_records', function (Blueprint $table) {
                $table->json('import_metadata')->nullable();
            });
        }

        DB::transaction(function () {
            DB::table('attendance_records')->where('source', AttendanceRecord::SOURCE_ORANGEHRM)
                ->whereNotNull('flags')->whereNull('import_metadata')->chunkById(500, function ($records) {
                    foreach ($records as $record) {
                        $flags = json_decode($record->flags, true, flags: JSON_THROW_ON_ERROR);
                        if (!isset($flags['orangehrm_record_ids'])) {
                            continue;
                        }

                        $metadata = array_intersect_key($flags, array_flip([
                            'orangehrm_record_ids', 'orangehrm_unverified_checkout_utc',
                        ]));
                        $flags = array_values(array_diff_key($flags, $metadata));
                        if (isset($metadata['orangehrm_unverified_checkout_utc'])) {
                            $flags[] = AttendanceRecord::FLAG_ORANGEHRM_DURATION_UNVERIFIED;
                        }
                        DB::table('attendance_records')->where('id', $record->id)->update([
                            'flags' => $flags ? json_encode($flags, JSON_THROW_ON_ERROR) : null,
                            'import_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                        ]);
                    }
                });
        });
    }

    public function down(): void
    {
        if (DB::table('attendance_records')->whereNotNull('import_metadata')->exists()) {
            throw new RuntimeException('Attendance import references must be preserved before reverting this migration.');
        }

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('import_metadata');
        });
    }
};
