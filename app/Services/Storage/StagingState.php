<?php

namespace App\Services\Storage;

enum StagingState: string
{
    case Active = 'actif';
    case Creating = 'en création';
    case Abandoned = 'abandonné';
    case Expired = 'expiré';
}