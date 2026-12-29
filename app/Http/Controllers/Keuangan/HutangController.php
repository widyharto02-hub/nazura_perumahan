<?php
namespace App\Http\Controllers\Keuangan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pengaturan\HakAksesController;
use App\Models\Bank;
use App\Models\Hutang;
use App\Models\LokasiKavling;
use App\Models\Pemasukan;
use App\Models\Pengeluaran;
use App\Traits\LogAktivitasTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class HutangController extends Controller
{
    use LogAktivitasTrait;
    public function index(Request $request)
    {
        Carbon::setLocale('id');

        $permissions = HakAksesController::getUserPermissions();

        if ($request->ajax()) {
            $data = Hutang::with('lokasi')->orderByDesc('tanggal_hutang');

            if ($request->filled('filter_tanggal')) {
                $data->whereDate('tanggal_hutang', $request->filter_tanggal);
            }

            return DataTables::of($data)
                ->addIndexColumn()
                ->addColumn('tanggal_hutang', function ($row) {
                    return Carbon::parse($row->tanggal_hutang)->translatedFormat('j F Y');
                })
                ->addColumn('lokasi', function ($row) {
                    return $row->lokasi?->nama_kavling ?? '-';
                })
                ->editColumn('nominal', function ($row) {
                    return '
                    <div class="d-flex justify-content-between harga-format w-100">
                        <span>Rp.</span>
                        <span>' . number_format($row->nominal, 0, ',', '.') . '</span>
                    </div>';
                })
                ->addColumn('lampiran', function ($row) {
                    if ($row->lampiran) {
                        return '<button class="btn btn-sm btn-success show-lampiran" data-file="' . e($row->lampiran) . '" data-toggle="modal" data-target="#modallampiran">Lihat</button>';
                    }
                    return '-';
                })
                ->editColumn('status', function ($row) {
                    $badge = match ($row->status) {
                        1       => '<span class="badge bg-danger">Belum Lunas</span>',
                        2       => '<span class="badge bg-success">Sudah Lunas</span>',
                        default => '<span class="badge bg-warning">Status Tidak Dikenal</span>',
                    };

                    if ($row->status == 1) {
                        $sisaBayar = number_format($row->sisa_bayar, 0, ',', '.');
                        return $badge . '<br><small class="text-muted">Sisa Bayar: Rp. ' . $sisaBayar . '</small>';
                    }

                    if ($row->tgl_pelunasan) {
                        $tglPelunasan = Carbon::parse($row->tgl_pelunasan)->translatedFormat('j F Y');
                        return $badge . '<br><small class="text-muted">Tgl Pelunasan: ' . $tglPelunasan . '</small>';
                    }

                    return $badge;
                })
                ->filterColumn('tanggal_hutang', function ($query, $keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->WhereDate('tanggal_hutang', 'like', "%{$keyword}%");
                    });
                })
                ->addColumn('action', function ($row) use ($permissions) {
                    $editUrl    = route('hutang.edit', $row->id);
                    $deleteUrl  = route('hutang.destroy', $row->id);
                    $riwayatUrl = route('hutang.riwayat', $row->id);

                    $btn = '<div class="d-flex justify-content-center flex-wrap">';
                    $btn .= '<button class="btn btn-info btn-xs mx-1 riwayat-button"
                            data-id="' . e($row->id) . '"
                            data-url="' . e($riwayatUrl) . '">Riwayat</button>';

                    if ($permissions['edit']) {
                        $btn .= '<button class="btn btn-primary btn-xs mx-1 edit-button"
                                data-id="' . e($row->id) . '"
                                data-url="' . e($editUrl) . '">Edit</button>';
                    }

                    if ($permissions['hapus']) {
                        if (! empty($row->id_barang_masuk)) {
                            $btn .= '<button type="button" class="btn btn-danger btn-xs mx-1" disabled title="Hutang supplier dari barang masuk tidak dapat dihapus">Hapus</button>';
                        } else {
                            $btn .= '<form action="' . e($deleteUrl) . '" method="POST" style="display:inline;">
                    ' . csrf_field() . method_field('DELETE') . '
                    <button type="submit" class="delete-button btn btn-danger btn-xs mx-1">
                        Hapus
                    </button>
                    </form>';
                        }
                    }
                    $btn .= '</div>';
                    return $btn;
                })
                ->rawColumns(['action', 'tanggal_hutang', 'nominal', 'status'])
                ->make(true);
        }

        $bankList = Bank::all();
        $lokasiList = LokasiKavling::orderBy('urutan')->orderBy('nama_kavling')->get();

        return view('admin.keuangan.hutang.index', compact('permissions', 'bankList', 'lokasiList'));
    }

    public function edit($id)
    {
        $list = Hutang::findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data'   => $list,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'tanggal_hutang' => 'required|date',
            'nominal'        => 'required',
            'id_bank'        => 'required',
            'id_lokasi'      => 'nullable|integer|exists:lokasi_kavling,id',
            'lampiran'       => 'required|file|mimes:jpg,jpeg,png,pdf,webp|max:2048',
            'deskripsi'      => 'required',
        ], [
            'tanggal_hutang.required' => 'Tanggal hutang wajib diisi.',
            'tanggal_hutang.date'     => 'Tanggal hutang harus berupa tanggal.',
            'nominal.required'        => 'Nominal wajib diisi.',
            'id_bank.required'        => 'Bank wajib diisi.',
            'id_lokasi.exists'        => 'Lokasi yang dipilih tidak valid.',
            'lampiran.required'       => 'Lampiran wajib diisi.',
            'lampiran.file'           => 'Lampiran harus berupa file.',
            'lampiran.mimes'          => 'Format lampiran harus jpg, jpeg, png, atau pdf.',
            'lampiran.max'            => 'Ukuran file maksimal 2MB.',
            'deskripsi.required'      => 'Deskripsi wajib diisi.',
        ]);

        DB::beginTransaction();
        try {

            $db = [
                'tanggal_hutang' => $request->tanggal_hutang,
                'deskripsi'      => $request->deskripsi,
                'nominal'        => str_replace('.', '', $request->nominal),
                'id_bank'        => $request->id_bank,
                'id_lokasi'      => $request->id_lokasi,
                'status'         => 1,
                'terbayar'       => 0,
                'sisa_bayar'     => str_replace('.', '', $request->nominal),
                'tgl_pelunasan'  => null,
            ];

            if ($request->hasFile('lampiran')) {
                $file     = $request->file('lampiran');
                $ext      = $file->getClientOriginalExtension();
                $filename = Str::random(25) . '.' . $ext;

                $file->move(public_path('assets/keuangan/pemasukan/'), $filename);

                $db['lampiran'] = $filename;
            }

            $hutang = Hutang::create($db);
            $this->logCreate('Hutang', $hutang->id);

            Pemasukan::create([
                'id_hutang'             => $hutang->id,
                'tanggal'               => $request->tanggal_hutang,
                'nominal'               => str_replace('.', '', $request->nominal),
                'id_bank'               => $request->id_bank,
                'lampiran'              => $filename,
                'id_kategori_transaksi' => 6,
                'keterangan'            => $request->deskripsi,
            ]);

            DB::commit();

            return response()->json(['status' => 'success']);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::info('Error Store Hutang:' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'error'  => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $data = Hutang::findOrFail($id);

        $rules = [
            'tanggal_hutang' => 'required|date',
            'nominal'        => 'required',
            'id_bank'        => 'required',
            'id_lokasi'      => 'nullable|integer|exists:lokasi_kavling,id',
            'deskripsi'      => 'required',
        ];

        if (empty($data->lampiran)) {
            $rules['lampiran'] = 'required|file|mimes:jpg,jpeg,png,pdf|max:2048';
        } elseif ($request->hasFile('lampiran')) {
            $rules['lampiran'] = 'file|mimes:jpg,jpeg,png,pdf|max:2048';
        }

        $request->validate($rules, [
            'tanggal_hutang.required' => 'Tanggal hutang wajib diisi.',
            'tanggal_hutang.date'     => 'Tanggal hutang harus berupa tanggal.',
            'nominal.required'        => 'Nominal wajib diisi.',
            'id_bank.required'        => 'Bank wajib diisi.',
            'id_lokasi.exists'        => 'Lokasi yang dipilih tidak valid.',
            'lampiran.required'       => 'Lampiran wajib diisi.',
            'lampiran.file'           => 'Lampiran harus berupa file.',
            'lampiran.mimes'          => 'Format lampiran harus jpg, jpeg, png, atau pdf.',
            'lampiran.max'            => 'Ukuran file maksimal 2MB.',
            'deskripsi.required'      => 'Deskripsi wajib diisi.',
        ]);

        DB::beginTransaction();
        try {

            $nominalBaru = (int) str_replace('.', '', $request->nominal);
            $terbayar    = (int) Pengeluaran::where('id_hutang', $id)
                ->where('id_kategori_transaksi', 10)
                ->sum('nominal');
            $sisaBayar   = max(0, $nominalBaru - $terbayar);

            $db = [
                'tanggal_hutang' => $request->tanggal_hutang,
                'deskripsi'      => $request->deskripsi,
                'nominal'        => $nominalBaru,
                'id_bank'        => $request->id_bank,
                'id_lokasi'      => $request->id_lokasi,
                'terbayar'       => $terbayar,
                'sisa_bayar'     => $sisaBayar,
                'status'         => $sisaBayar == 0 ? 2 : 1,
                'tgl_pelunasan'  => $sisaBayar == 0 ? ($data->tgl_pelunasan ?? Carbon::now()) : null,
            ];

            $filename = $data->lampiran;

            if ($request->hasFile('lampiran')) {
                if (! empty($data->lampiran) && file_exists(public_path('assets/keuangan/pemasukan/' . $data->lampiran))) {
                    unlink(public_path('assets/keuangan/pemasukan/' . $data->lampiran));
                }

                $file     = $request->file('lampiran');
                $ext      = $file->getClientOriginalExtension();
                $filename = Str::random(25) . '.' . $ext;
                $file->move(public_path('assets/keuangan/pemasukan/'), $filename);

                $db['lampiran'] = $filename;
            }

            $data->update($db);
            $this->logEdit('Hutang', $data->id);

            $pemasukan = Pemasukan::where('id_hutang', $id)->first();
            $pemasukan->update([
                'tanggal'  => $request->tanggal_hutang,
                'nominal'  => str_replace('.', '', $request->nominal),
                'lampiran' => $filename,
            ]);

            DB::commit();

            return response()->json(['status' => 'success']);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::info('Error Update Hutang:' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'error'  => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $data = Hutang::findOrFail($id);
            if (! empty($data->id_barang_masuk)) {
                DB::rollBack();

                return response()->json([
                    'status'  => 'error',
                    'message' => 'Hutang supplier yang berasal dari barang masuk tidak dapat dihapus.',
                ], 403);
            }
            if (! empty($data->lampiran) && file_exists(public_path('assets/keuangan/pemasukan/' . $data->lampiran))) {
                unlink(public_path('assets/keuangan/pemasukan/' . $data->lampiran));
            }

            $pemasukan = Pemasukan::where('id_hutang', $id)->first();
            if ($pemasukan) {
                if (! empty($pemasukan->lampiran) && file_exists(public_path('assets/keuangan/pemasukan/' . $pemasukan->lampiran))) {
                    unlink(public_path('assets/keuangan/pemasukan/' . $pemasukan->lampiran));
                }
                $pemasukan->delete();
            }

            $pengeluaran = Pengeluaran::where('id_hutang', $id)->first();
            if ($pengeluaran) {
                if (! empty($pengeluaran->lampiran) && file_exists(public_path('assets/keuangan/pengeluaran/' . $pengeluaran->lampiran))) {
                    unlink(public_path('assets/keuangan/pengeluaran/' . $pengeluaran->lampiran));
                }
                $pengeluaran->delete();
            }

            $this->logDelete('Hutang', $data->id);
            $data->delete();

            DB::commit();

            return response()->json(['status' => 'success']);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::info('Error Delete Hutang:' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'error'  => $e->getMessage(),
            ], 500);
        }
    }

    public function riwayat($id)
    {
        $hutang = Hutang::find($id);

        if (! $hutang) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Data hutang tidak ditemukan.',
            ], 404);
        }

        $pembayaran = Pengeluaran::where('id_hutang', $id)
            ->where('id_kategori_transaksi', 10)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $totalBayar = $pembayaran->sum('nominal');

        $detail = $pembayaran->map(function ($row) {
            $bank = Bank::find($row->id_bank);

            return [
                'id'           => $row->id,
                'tanggal'      => Carbon::parse($row->tanggal)->translatedFormat('j F Y'),
                'nominal'      => number_format($row->nominal, 0, ',', '.'),
                'rekening'     => $bank ? $bank->nama : '-',
                'keterangan'   => $row->keterangan ?: '-',
                'lampiran'     => $row->lampiran,
                'lampiran_url' => $row->lampiran
                    ? asset('assets/keuangan/pengeluaran/' . $row->lampiran)
                    : null,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data'   => [
                'hutang'     => [
                    'id'         => $hutang->id,
                    'deskripsi'  => $hutang->deskripsi,
                    'nominal'    => number_format($hutang->nominal, 0, ',', '.'),
                    'terbayar'   => number_format($hutang->terbayar, 0, ',', '.'),
                    'sisa_bayar' => number_format($hutang->sisa_bayar, 0, ',', '.'),
                ],
                'pembayaran' => $detail,
                'total'      => number_format($totalBayar, 0, ',', '.'),
            ],
        ]);
    }

    public function getSisaBayar($id)    {
        $hutang = Hutang::find($id);

        if (! $hutang) {
            return response()->json(['sisa_bayar' => 0], 404);
        }

        return response()->json(['sisa_bayar' => $hutang->sisa_bayar]);
    }
}
