<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

class PhotoDetector
{
    private const SYSTEM = 'Kamu membantu mahasiswa mengisi laporan barang hilang atau temuan di kampus. '
        .'Lihat foto dan kenali barangnya dengan jujur. Jangan menyalin nomor kartu, nama, atau data pribadi yang terbaca.';

    public function __construct(private GeminiClient $gemini) {}

    public function detect(UploadedFile $photo): ?array
    {
        if (! GeminiClient::enabled()) {
            return null;
        }

        $slugs = Category::orderBy('name')->pluck('slug')->all();
        $task = 'Kenali barang di foto. Isi dalam bahasa Indonesia: title (nama barang singkat, maksimal 60 karakter), '
            .'category_slug (pilih satu dari: '.implode(', ', $slugs).'), description (1 sampai 2 kalimat ciri yang terlihat), '
            .'color, brand (kosongkan bila tidak terlihat), sensitive (true bila foto memuat kartu identitas, KTM, KTP, '
            .'atau kartu bank yang datanya terbaca).';

        try {
            $result = $this->gemini->generate([
                ['image' => base64_encode((string) file_get_contents($photo->getRealPath())), 'mime' => $photo->getMimeType()],
                ['text' => $task],
            ], $this->schema(), self::SYSTEM, config('findit.ai.detect_timeout'));
        } catch (Throwable $e) {
            Log::warning('Deteksi foto gagal: '.$e->getMessage());

            return null;
        }

        if (! is_array($result) || blank($result['title'] ?? null)) {
            return null;
        }

        $slug = $result['category_slug'] ?? null;

        return [
            'title' => mb_substr((string) $result['title'], 0, 80),
            'category_slug' => in_array($slug, $slugs, true) ? $slug : null,
            'description' => mb_substr((string) ($result['description'] ?? ''), 0, 2000),
            'color' => filled($result['color'] ?? null) ? mb_substr((string) $result['color'], 0, 30) : null,
            'brand' => filled($result['brand'] ?? null) ? mb_substr((string) $result['brand'], 0, 40) : null,
            'sensitive' => (bool) ($result['sensitive'] ?? false),
        ];
    }

    private function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
                'category_slug' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'color' => ['type' => 'string'],
                'brand' => ['type' => 'string'],
                'sensitive' => ['type' => 'boolean'],
            ],
            'required' => ['title', 'category_slug', 'description', 'color', 'brand', 'sensitive'],
        ];
    }
}
