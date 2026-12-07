<?php

namespace App\Documents\Pdf;

use App\Documents\Brand\ColorMix;
use InvalidArgumentException;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use RuntimeException;

/**
 * mPDF driver. The cover occupies a named page without margins, header or footer;
 * the body follows on "main" pages.
 */
final class MpdfEngine implements PdfEngine
{
    public const NAME = 'mpdf';

    public function __construct(
        private readonly string $fontsPath,
        private readonly string $tempPath,
    ) {}

    public function render(PdfDocument $document): PdfResult
    {
        if (! ColorMix::isHex($document->coverBackground)) {
            throw new InvalidArgumentException('The cover background color must use the #rrggbb format.');
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $this->workingDirectory($document->fonts),
            'fontDir' => [$this->fontsPath],
            'fontdata' => $document->fonts,
            'default_font' => 'body',
        ]);

        $mpdf->SetTitle($document->title);
        $mpdf->WriteHTML($document->css.$this->pageRules($document->coverBackground), HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML(
            '<htmlpageheader name="h">'.$document->headerHtml.'</htmlpageheader>'
            .'<htmlpagefooter name="f">'.$document->footerHtml.'</htmlpagefooter>'
            .($document->coverHtml !== '' ? '<div class="cover">'.$document->coverHtml.'</div>' : '')
            .'<div class="main">'.$document->bodyHtml.'</div>'
        );

        return new PdfResult((string) $mpdf->Output('', Destination::STRING_RETURN), (int) $mpdf->page, self::NAME);
    }

    /**
     * mPDF working folder. The configured one if writable; otherwise a
     * folder in the system temporary directory, specific to the process user. The case
     * arises when the command line and the web server do not run under the same account.
     *
     * @param  array<string, array<string, string>>  $fonts
     */
    private function workingDirectory(array $fonts): string
    {
        // mPDF caches font metrics by family name ("body", "display").
        // Two themes give those same names to different files: each therefore gets its own folder.
        $fontSet = substr(hash('sha256', (string) json_encode($fonts)), 0, 12);
        $configured = rtrim($this->tempPath, '/').'/'.$fontSet;

        if ($this->usable($configured)) {
            return $configured;
        }

        $owner = function_exists('posix_geteuid') ? (string) posix_geteuid() : 'commun';
        $fallback = rtrim(sys_get_temp_dir(), '/').'/folio-mpdf-'.$owner.'-'.$fontSet;

        if (! $this->usable($fallback, private: true)) {
            throw new RuntimeException("Le moteur PDF n'a aucun dossier de travail inscriptible ({$configured}).");
        }

        return $fallback;
    }

    /**
     * @param  bool  $private  folder in the shared temporary directory: it must belong to us,
     *                         be readable only by us and not be a symbolic link
     */
    private function usable(string $directory, bool $private = false): bool
    {
        if (! is_dir($directory) && ! @mkdir($directory, $private ? 0700 : 0775, true) && ! is_dir($directory)) {
            return false;
        }

        if ($private) {
            if (is_link($directory) || (function_exists('posix_geteuid') && fileowner($directory) !== posix_geteuid())) {
                return false;
            }

            // The folder belongs to us: it is locked down again if it had been created more open.
            @chmod($directory, 0700);
            clearstatcache(true, $directory);

            if ((fileperms($directory) & 0077) !== 0) {
                return false;
            }
        }

        // mPDF writes to an "mpdf" subfolder, possibly already created by another account.
        $inner = $directory.'/mpdf';

        return is_writable($directory) && (! file_exists($inner) || (is_dir($inner) && is_writable($inner)));
    }

    private function pageRules(string $coverBackground): string
    {
        return <<<CSS

@page cover { margin: 0; background-color: {$coverBackground}; odd-header-name: _blank; even-header-name: _blank; odd-footer-name: _blank; even-footer-name: _blank; }
@page main { margin: 28mm 20mm 24mm 20mm; margin-header: 12mm; margin-footer: 10mm; odd-header-name: html_h; even-header-name: html_h; odd-footer-name: html_f; even-footer-name: html_f; }
div.cover { page: cover; }
div.main { page: main; }
CSS;
    }
}
