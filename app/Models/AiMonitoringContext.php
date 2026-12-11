<?php

namespace App\Models;

/** In-memory read projection only: never persisted as a legacy ApiConnection. */
class AiMonitoringContext extends ApiConnection
{
    public $timestamps = false;
}
