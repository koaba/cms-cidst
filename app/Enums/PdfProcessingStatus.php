<?php

namespace App\Enums;

/** Etat du traitement differe (compression puis filigrane) d'un PDF. Null = aucun traitement differe. */
enum PdfProcessingStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
}
