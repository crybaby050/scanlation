<?php

namespace App\Services\Import;

interface PageSource
{
    /**
     * @return iterable<ImageCandidate>
     */
    public function candidates(): iterable;
}