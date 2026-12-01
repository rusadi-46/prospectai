<?php

namespace App\Http\Controllers\WhatsApp;

use App\Domain\WhatsApp\Services\WaImages;
use App\Domain\WhatsApp\Services\WaTemplates;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WaImageController extends Controller
{
    public function __construct(private WaImages $images, private WaTemplates $templates) {}

    public function store(Request $request, string $key): RedirectResponse
    {
        abort_unless(in_array($key, $this->templates->keys(), true), 404);
        $request->validate(
            ['image' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:'.WaImages::MAX_KB],
            [
                'image.image' => 'Gambar harus JPG, PNG, atau WebP.',
                'image.mimes' => 'Gambar harus JPG, PNG, atau WebP.',
                'image.max' => 'Ukuran gambar maksimal 2 MB.',
                'image.uploaded' => 'Gambar gagal diunggah. Periksa ukuran berkas.',
            ],
        );
        $this->images->store($key, $request->file('image'));

        return back()->with('success', 'Gambar template disimpan.');
    }

    public function destroy(string $key): RedirectResponse
    {
        abort_unless(in_array($key, $this->templates->keys(), true), 404);
        $this->images->remove($key);

        return back()->with('success', 'Gambar template dihapus.');
    }

    /** Publik tetapi hanya lewat tautan bertanda tangan (middleware signed:relative). */
    public function show(string $file): StreamedResponse
    {
        $path = $this->images->filePath($file);
        abort_unless($this->images->exists($path), 404);

        return Storage::disk($this->images->disk())->response($path, null, ['X-Content-Type-Options' => 'nosniff']);
    }
}
