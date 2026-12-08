<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;
    protected $table = 'customer';
    protected $fillable = [
        'kode_customer',
        'tanggal_verif',
        'id_lokasi',
        'id_kavling',
        'hrg_jual',
        'biaya_surat',
        'peningkatan_mutu',
        'total_harga',
        'estimasi_plafon',
        'sbum',
        'id_status_progres',
        'nama_lengkap',
        'nik',
        'jenis_kelamin',
        'tempat_lahir',
        'tgl_lahir',
        'alamat_ktp',
        'alamat_domisili',
        'status_pernikahan',
        'nama_p',
        'nik_p',
        'no_bpjs_kes',
        'nama_saudara',
        'no_telp_saudara',
        'jenis_perumahan',
        'no_telp',
        'email',
        'npwp',
        'pekerjaan',
        'id_marketing',
        'jenis_pembelian',
        'sumber_prospek',
        'an_surat_cash',
        'termin_x_cash_b',
        'stt_arsip',
        'besaran_dp',
        'diskon',
        'id_admin_pemberkasan',
    ];

    public function persyaratan()
    {
        return $this->hasOne(PersyaratanLegal::class, 'id_customer');
    }

    public function marketing()
    {
        return $this->belongsTo(MarketingOffline::class, 'id_marketing');
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class, 'id_bank');
    }

    public function lokasi()
    {
        return $this->belongsTo(LokasiKavling::class, 'id_lokasi');
    }

    public function kavling()
    {
        return $this->belongsTo(KavlingPeta::class, 'id_kavling');
    }

    public function progres()
    {
        return $this->belongsTo(ProgresListPenjualan::class, 'id_status_progres');
    }

    public function lokasiKavling()
    {
        return $this->belongsTo(LokasiKavling::class, 'id_lokasi');
    }

    public function kavlingPeta()
    {
        return $this->belongsTo(KavlingPeta::class, 'id_kavling');
    }

    public function akadDetail()
    {
        return $this->hasMany(AkadDetail::class, 'id_customer');
    }

    public function updateProgresSetelahSp3k(): void
    {
        $sudahAkad = $this->akadDetail()
            ->where('status', 2)
            ->whereIn('id_akad', Akad::select('id'))
            ->exists();

        // SP3K tidak boleh menurunkan progres Akad, Serah Terima, atau pembelian cash.
        $this->newQuery()->whereKey($this->getKey())
            ->whereIn('id_status_progres', [1, 2, 4, 7])
            ->update(['id_status_progres' => $sudahAkad ? 3 : 4]);
    }

    public function piutangs()
    {
        return $this->hasMany(Piutang::class, 'id_customer');
    }

    public function pemasukans()
    {
        return $this->hasMany(Pemasukan::class, 'id_customer');
    }

    public function wawancara()
    {
        return $this->hasMany(Wawancara::class, 'id_customer');
    }

    public function adminPemberkasan()
    {
        return $this->belongsTo(\App\Models\AdminPemberkasan::class, 'id_admin_pemberkasan');
    }

    public $timestamps = false;
}
