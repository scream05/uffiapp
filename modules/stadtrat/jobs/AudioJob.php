<?php

namespace humhub\modules\stadtrat\jobs;

use humhub\modules\queue\LongRunningActiveJob;
use humhub\modules\stadtrat\components\Erklaert;

/** Vorlesefassung erzeugen und prüfen (Piper, Abschrift Whisper, beide lokal; Abgleich Claude) */
class AudioJob extends LongRunningActiveJob
{
    public int $sitzungId;

    public function run()
    {
        Erklaert::audio($this->sitzungId);
    }
}
