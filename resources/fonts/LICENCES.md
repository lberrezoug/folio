# Fonts embedded in PDF documents

All these fonts are licensed under the SIL Open Font License 1.1 (OFL), which allows
embedding them in documents. None of them declares a Reserved Font Name.

| Family | Files | Source | Notes |
| --- | --- | --- | --- |
| Geist | `Geist-*.ttf` | https://github.com/vercel/geist-font (release v1.9.2) | static TTF, unmodified |
| Manrope | `Manrope-*.ttf` | https://github.com/google/fonts/tree/main/ofl/manrope | static instances (400, 600) of the variable font, made with fontTools 4.55.3 |
| Onest | `Onest-*.ttf` | https://github.com/google/fonts/tree/main/ofl/onest | static instances (400, 600) of the variable font, made with fontTools 4.55.3 |
| IBM Plex Sans | `IBMPlexSans-*.ttf` | https://github.com/IBM/plex | static TTF, unmodified |
| IBM Plex Mono | `IBMPlexMono-*.ttf` | https://github.com/google/fonts/tree/main/ofl/ibmplexmono | static TTF, unmodified |
| Inter | `Inter-*.ttf` | https://github.com/rsms/inter (version 4.1) | static TTF, unmodified |
| Spectral | `Spectral-*.ttf` | https://github.com/google/fonts/tree/main/ofl/spectral | static TTF, unmodified |

Geist, Manrope, Spectral and IBM Plex Mono have no narrow no-break space (U+202F), used as the
thousands separator of amounts: Folio replaces it with a no-break space (U+00A0) in PDFs that use
one of them (`App\Pdf\PdfTypography`, checked by `PdfTypographyTest`).

License text: https://openfontlicense.org
