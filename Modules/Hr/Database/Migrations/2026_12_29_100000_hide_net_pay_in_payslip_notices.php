<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')->where('data', 'like', '%Payslip ready%')->orderBy('id')->chunk(500, function ($rows) {
            foreach ($rows as $row) {
                $data = json_decode($row->data, true);
                if (($data['t']['title'] ?? $data['title'] ?? null) !== 'Payslip ready') {
                    continue;
                }
                $month = $data['t']['params']['month'] ?? null;
                $data['message'] = $month ? "Your payslip for {$month} is ready." : 'Your payslip is ready.';
                if (isset($data['t'])) {
                    $data['t']['message'] = $month ? 'Your payslip for :month is ready.' : 'Your payslip is ready.';
                    $data['t']['params'] = $month ? ['month' => $month] : [];
                }
                DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode($data)]);
            }
        });
    }

    public function down(): void {}
};
