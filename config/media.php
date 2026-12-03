<?php

return [

    // Galerie simple d'un article
    'max_gallery_images' => 20,

    // Diaporamas liés à un article
    'max_diaporamas' => 4,
    'max_images_per_diaporama' => 10,

    // Vidéos liées à un article
    'max_videos' => 5,
    'max_video_upload_kb' => 15360, // 15 Mo

    // Documents PDF (articles, catégories, documents PDF autonomes)
    'max_pdfs' => 10,
    'max_pdf_upload_kb' => (int) env('MEDIA_MAX_PDF_UPLOAD_KB', 40960), // 40 Mo par PDF ; rester <= upload_max_filesize et post_max_size de PHP

    // Conversion automatique des images JPEG et PNG en WebP a l'envoi (l'original n'est pas conserve).
    // Le WebP n'est garde que s'il est plus leger que l'original. Coupe-circuit : MEDIA_WEBP=false.
    'webp' => [
        'enabled' => (bool) env('MEDIA_WEBP', true),
        'quality' => 82,
    ],

];
