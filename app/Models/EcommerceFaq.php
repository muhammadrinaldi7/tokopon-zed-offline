<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcommerceFaq extends Model
{
    public const CATEGORY_HARGA_PROMO = 'harga_promo';
    public const CATEGORY_CICILAN = 'cicilan';
    public const CATEGORY_TUKAR_TAMBAH = 'tukar_tambah';
    public const CATEGORY_SECOND_IMEI = 'second_imei';
    public const CATEGORY_GARANSI_KENDALA = 'garansi_kendala';
    public const CATEGORY_UMUM = 'umum';

    protected $guarded = ['id'];

    protected $casts = [
        'business_unit_id' => 'integer',
        'sort_order' => 'integer',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'business_unit_id');
    }

    /**
     * Daftar kategori FAQ resmi beserta label tampilan.
     *
     * @return array<int, array{key:string, label:string, description:string}>
     */
    public static function categoryCatalog(): array
    {
        return [
            [
                'key' => self::CATEGORY_HARGA_PROMO,
                'label' => 'Harga & Promo',
                'description' => 'Ketentuan harga, promo berjalan, cashback, dan bonus pembelian',
            ],
            [
                'key' => self::CATEGORY_CICILAN,
                'label' => 'Kredit & Pembayaran',
                'description' => 'Kartu kredit, pengajuan cicilan, dokumen, dan persetujuan pembiayaan',
            ],
            [
                'key' => self::CATEGORY_TUKAR_TAMBAH,
                'label' => 'Tukar Tambah',
                'description' => 'Penilaian unit lama dan ketentuan tukar tambah di toko',
            ],
            [
                'key' => self::CATEGORY_SECOND_IMEI,
                'label' => 'iPhone, IMEI & Unit Second',
                'description' => 'Perbedaan iBox & Inter, status IMEI, SIM Indonesia, dan keamanan unit second',
            ],
            [
                'key' => self::CATEGORY_GARANSI_KENDALA,
                'label' => 'Garansi & Kendala Unit',
                'description' => 'Baterai, layar, unit mati mendadak, klaim garansi, dan panduan iCloud',
            ],
            [
                'key' => self::CATEGORY_UMUM,
                'label' => 'Informasi Umum',
                'description' => 'Informasi operasional toko, layanan cabang, dan bantuan CS',
            ],
        ];
    }

    /**
     * Mapping key kategori => label.
     *
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        $map = [];
        foreach (self::categoryCatalog() as $cat) {
            $map[$cat['key']] = $cat['label'];
        }
        return $map;
    }

    /**
     * Daftar key kategori yang valid.
     *
     * @return array<int, string>
     */
    public static function allowedCategoryKeys(): array
    {
        return array_keys(self::categoryLabels());
    }

    public static function categoryLabelFor(?string $category): string
    {
        $labels = self::categoryLabels();
        $key = (string) ($category ?: self::CATEGORY_UMUM);
        return $labels[$key] ?? 'Informasi Umum';
    }

    /**
     * 23 daftar FAQ awal bawaan Syihab Store.
     *
     * @return array<int, array{category:string, question:string, answer:string, sort_order:int, is_featured:bool, is_active:bool}>
     */
    public static function defaultSeedRows(): array
    {
        return [
            // Harga & Promo
            [
                'category' => self::CATEGORY_HARGA_PROMO,
                'question' => 'Apakah harga masih bisa nego?',
                'answer' => 'Harga mengikuti ketentuan toko. Namun, kami bisa bantu cek apakah terdapat promo atau penawaran yang sedang berlaku.',
                'sort_order' => 1,
                'is_featured' => true,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_HARGA_PROMO,
                'question' => 'Apakah ada promo hari ini?',
                'answer' => 'Ada beberapa program promo yang dapat berubah sesuai periode. Boleh tahu produk yang Kakak incar?',
                'sort_order' => 2,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_HARGA_PROMO,
                'question' => 'Apakah harga online sama dengan store?',
                'answer' => 'Harga dan program dapat mengikuti ketentuan masing-masing kanal penjualan. Kami bantu cek informasi yang berlaku.',
                'sort_order' => 3,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_HARGA_PROMO,
                'question' => 'Apakah ada cashback?',
                'answer' => 'Kami bantu cek program cashback yang sedang berlaku untuk produk tersebut.',
                'sort_order' => 4,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_HARGA_PROMO,
                'question' => 'Apakah ada bonus aksesori?',
                'answer' => 'Kami bantu cek apakah terdapat bonus atau bundling untuk pembelian produk tersebut.',
                'sort_order' => 5,
                'is_featured' => false,
                'is_active' => true,
            ],

            // Kredit & Pembayaran
            [
                'category' => self::CATEGORY_CICILAN,
                'question' => 'Bisa menggunakan kartu kredit?',
                'answer' => 'Kami bantu cek metode pembayaran kartu kredit dan bank yang bekerja sama.',
                'sort_order' => 6,
                'is_featured' => true,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_CICILAN,
                'question' => 'Berapa lama proses pengajuan?',
                'answer' => 'Waktu proses mengikuti kebijakan dan verifikasi pihak pembiayaan.',
                'sort_order' => 7,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_CICILAN,
                'question' => 'Apakah pengajuan pasti disetujui?',
                'answer' => 'Persetujuan mengikuti hasil analisis pihak pembiayaan, sehingga kami tidak dapat menjamin pengajuan pasti disetujui.',
                'sort_order' => 8,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_CICILAN,
                'question' => 'Dokumen apa yang dibutuhkan?',
                'answer' => 'Persyaratan dapat berbeda sesuai penyedia pembiayaan. Tim store akan membantu menjelaskan dokumen yang diperlukan.',
                'sort_order' => 9,
                'is_featured' => true,
                'is_active' => true,
            ],

            // Tukar Tambah
            [
                'category' => self::CATEGORY_TUKAR_TAMBAH,
                'question' => 'Apakah HP rusak bisa ditukar tambah?',
                'answer' => 'Kami bantu informasikan terlebih dahulu. Penerimaan unit bergantung pada jenis kerusakan dan kebijakan penilaian toko.',
                'sort_order' => 10,
                'is_featured' => true,
                'is_active' => true,
            ],

            // iPhone, IMEI & Unit Second
            [
                'category' => self::CATEGORY_SECOND_IMEI,
                'question' => 'Apa itu iPhone iBox?',
                'answer' => 'Istilah yang umum digunakan untuk menyebut unit iPhone distribusi resmi Indonesia melalui jaringan iBox.',
                'sort_order' => 11,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_SECOND_IMEI,
                'question' => 'Apa itu iPhone inter?',
                'answer' => 'Unit iPhone yang berasal dari pasar luar negeri dan bukan distribusi resmi Indonesia.',
                'sort_order' => 12,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_SECOND_IMEI,
                'question' => 'Apa perbedaan iBox dan inter?',
                'answer' => 'Perbedaan dapat mencakup asal distribusi, garansi, kode regional, dan ketentuan layanan.',
                'sort_order' => 13,
                'is_featured' => true,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_SECOND_IMEI,
                'question' => 'Apakah iPhone inter bisa menggunakan SIM Indonesia?',
                'answer' => 'Tergantung status IMEI, ketentuan operator, dan kondisi unit. Kami bantu cek terlebih dahulu.',
                'sort_order' => 14,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_SECOND_IMEI,
                'question' => 'Apakah IMEI sudah terdaftar?',
                'answer' => 'Kami bantu lakukan pengecekan status IMEI sesuai informasi unit.',
                'sort_order' => 15,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_SECOND_IMEI,
                'question' => 'Apakah iPhone inter memiliki garansi?',
                'answer' => 'Garansi bergantung pada kebijakan penjual dan jenis unit. Kami bantu jelaskan ketentuan garansi yang berlaku.',
                'sort_order' => 16,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_SECOND_IMEI,
                'question' => 'Apakah iPhone second aman?',
                'answer' => 'Keamanan dan kondisi unit perlu dipastikan melalui pengecekan fungsi, kondisi fisik, riwayat perangkat, serta status IMEI.',
                'sort_order' => 17,
                'is_featured' => true,
                'is_active' => true,
            ],

            // Garansi & Kendala Unit
            [
                'category' => self::CATEGORY_GARANSI_KENDALA,
                'question' => 'Baterai cepat habis, bagaimana?',
                'answer' => 'Mohon maaf atas kendalanya Kak. Kami bantu arahkan pengecekan agar penyebabnya dapat diketahui.',
                'sort_order' => 18,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_GARANSI_KENDALA,
                'question' => 'HP tiba-tiba mati?',
                'answer' => 'Mohon informasikan tipe unit dan sejak kapan kendala terjadi. Kami bantu koordinasikan pemeriksaan lebih lanjut.',
                'sort_order' => 19,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_GARANSI_KENDALA,
                'question' => 'Layar mengalami masalah?',
                'answer' => 'Kami bantu tindak lanjuti. Jika memungkinkan, silakan kirimkan foto atau video kendalanya.',
                'sort_order' => 20,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_GARANSI_KENDALA,
                'question' => 'Bagaimana klaim garansi?',
                'answer' => 'Klaim garansi mengikuti ketentuan garansi unit. Kami bantu cek dokumen pembelian dan jalur layanan yang sesuai.',
                'sort_order' => 21,
                'is_featured' => true,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_GARANSI_KENDALA,
                'question' => 'Bisa bantu login iCloud?',
                'answer' => 'Kami bisa memberikan panduan, tetapi password dan kode OTP tetap harus dijaga kerahasiaannya oleh pemilik akun.',
                'sort_order' => 22,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'category' => self::CATEGORY_GARANSI_KENDALA,
                'question' => 'Bagaimana jika barang mengalami kerusakan?',
                'answer' => 'Kami bantu catat keluhan dan koordinasikan dengan tim terkait untuk pemeriksaan sesuai ketentuan toko.',
                'sort_order' => 23,
                'is_featured' => false,
                'is_active' => true,
            ],
        ];
    }

    /**
     * Isi template 23 FAQ awal secara idempoten (tidak membuat duplikat).
     */
    public static function seedDefaultsIfMissing(): int
    {
        $inserted = 0;
        foreach (self::defaultSeedRows() as $row) {
            $existing = self::where('question', $row['question'])->first();
            if (!$existing) {
                self::create([
                    'business_unit_id' => null,
                    'category' => $row['category'],
                    'question' => $row['question'],
                    'answer' => $row['answer'],
                    'sort_order' => $row['sort_order'],
                    'is_featured' => $row['is_featured'],
                    'is_active' => $row['is_active'],
                ]);
                $inserted++;
            }
        }
        return $inserted;
    }
}
