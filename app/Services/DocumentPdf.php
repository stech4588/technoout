<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;

class DocumentPdf
{
    public function render(Quotation|Invoice $document, string $type, bool $issuing = false): PdfDocument
    {
        if ($type === 'invoice') {
            return Pdf::loadView('pdf.document', compact('document', 'type', 'issuing'));
        }

        $document->loadMissing('items');
        $products = Product::where('company_id', $document->company_id)
            ->whereIn('id', $document->items->pluck('product_id')->filter()->unique())
            ->get()->keyBy('id');
        $images = $products->map(fn (Product $product) => $this->localImage($product->thumbnail_url));
        $people = User::withTrashed()->where('company_id', $document->company_id)
            ->whereIn('id', array_filter([$document->prepared_by, $document->approved_by]))
            ->pluck('name', 'id');
        $logo = $this->localImage($document->business_snapshot['logo_path'] ?? null);
        if (! $logo && $document->company_id === Company::where('slug', Company::PRIMARY_SLUG)->value('id')) {
            $logo = $this->localImage('/brand/viatech-wordmark.png');
        }

        $pdf = Pdf::loadView('pdf.quotation', compact('document', 'products', 'images', 'people', 'logo', 'issuing'))
            ->setPaper('a4', 'landscape');
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $canvas->page_text(744, 570, 'Page {PAGE_NUM} of {PAGE_COUNT}', 'Helvetica', 8, [0.31, 0.38, 0.47]);

        return $pdf;
    }

    private function localImage(?string $url): ?string
    {
        if (! $url || parse_url($url, PHP_URL_HOST)) {
            return null;
        }

        $path = ltrim(rawurldecode(parse_url($url, PHP_URL_PATH) ?? ''), '/');
        foreach (['brand/' => public_path('brand'), 'images/' => public_path('images'), 'storage/' => storage_path('app/public')] as $prefix => $directory) {
            if (! str_starts_with($path, $prefix)) {
                continue;
            }

            $root = realpath($directory);
            $file = realpath($directory.'/'.substr($path, strlen($prefix)));
            if ($root === false || $file === false || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file) || filesize($file) > 2_000_000) {
                return null;
            }

            if (in_array($path, ['images/products/rfid-card-front.svg', 'images/products/rfid-card-back.svg', 'images/products/rfid-card-app.svg'], true)) {
                $svg = file_get_contents($file);
                if ($svg === false) {
                    return null;
                }

                // Flatten gradient fills in the built-in artwork for Dompdf.
                $svg = str_replace(['url(#background)', 'url(#card)'], ['#173554', '#e2ecf5'], $svg);

                return 'data:image/svg+xml;base64,'.base64_encode($svg);
            }

            $size = @getimagesize($file);
            if (! $size || $size[0] * $size[1] > 8_000_000 || ! in_array($size['mime'], ['image/png', 'image/jpeg', 'image/gif'], true)) {
                return null;
            }
            $contents = file_get_contents($file);

            return $contents === false ? null : 'data:'.$size['mime'].';base64,'.base64_encode($contents);
        }

        return null;
    }
}
