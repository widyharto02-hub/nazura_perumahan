<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProgresSp3kTest extends TestCase
{
    public function test_sp3k_respects_completed_akad_and_preserves_later_progress(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('customer', function (Blueprint $table) {
            $table->id();
            $table->integer('id_status_progres');
        });
        Schema::create('akad', fn (Blueprint $table) => $table->id());
        Schema::create('detail_akad', function (Blueprint $table) {
            $table->id();
            $table->integer('id_customer');
            $table->integer('id_akad');
            $table->integer('status');
        });
        DB::table('akad')->insert(['id' => 1]);

        // [progres awal, status detail akad, induk akad, progres akhir]
        $cases = [
            [4, 2, 1, 3], // SP3K lama diselaraskan dengan bukti hadir akad.
            [7, 2, 1, 3],
            [7, 1, 1, 4], // Baru terjadwal, belum hadir akad.
            [7, 2, 999, 4], // Detail tanpa induk akad tidak dianggap selesai.
            [2, null, null, 4],
            [3, null, null, 3], // Status Akad tetap dipertahankan.
            [5, 2, 1, 5], // Serah Terima tidak diturunkan menjadi Akad.
            [8, null, null, 8],
            [9, null, null, 9],
        ];

        foreach ($cases as [$before, $status, $akad, $after]) {
            $customer = Customer::create(['id_status_progres' => $before]);
            if ($status !== null) {
                DB::table('detail_akad')->insert([
                    'id_customer' => $customer->id, 'id_akad' => $akad, 'status' => $status,
                ]);
            }
            $customer->updateProgresSetelahSp3k();
            $this->assertSame($after, (int) $customer->fresh()->id_status_progres);
            $customer->updateProgresSetelahSp3k();
            $this->assertSame($after, (int) $customer->fresh()->id_status_progres);
        }
    }
}
