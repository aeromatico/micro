<?php

use Aero\Viral\Classes\Video\VideoPresets;
use October\Rain\Database\Updates\Seeder;

return new class extends Seeder
{
    public function run()
    {
        VideoPresets::install('bolivia-host', 'Bolivia Host · promo de producto');
    }
};
