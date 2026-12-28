<?php namespace Aero\Sites\Models;

use Aero\Sites\Classes\PanelAppearance;
use Model;

/**
 * Apariencia de los títulos del panel. Todo campo vacío = original.
 */
class Appearance extends Model
{
    public $implement = ['System.Behaviors.SettingsModel'];

    public $settingsCode = 'aero_sites_appearance';

    public $settingsFields = 'fields.yaml';

    public function getHeadingFontOptions(): array
    {
        return ['' => '— Original —', 'system-ui' => 'Del sistema'] + array_combine(
            $fonts = ['Inter', 'Manrope', 'Plus Jakarta Sans', 'DM Sans', 'Outfit', 'Sora', 'Space Grotesk', 'Playfair Display', 'JetBrains Mono'],
            $fonts
        );
    }

    public function getHeadingWeightOptions(): array
    {
        return ['' => '— Original —', '300' => 'Fina', '400' => 'Normal', '500' => 'Media', '600' => 'Seminegrita', '700' => 'Negrita', '800' => 'Extra'];
    }

    public function getHeadingTransformOptions(): array
    {
        return ['' => '— Original —', 'none' => 'Como está escrito', 'uppercase' => 'MAYÚSCULAS', 'capitalize' => 'Cada Palabra', 'lowercase' => 'minúsculas'];
    }

    public function getLabelTransformOptions(): array
    {
        return $this->getHeadingTransformOptions();
    }

    /** Un campo por cada entrada del menú; la clave sale del texto original. */
    public function menuTextFields(): array
    {
        $fields = [];

        foreach (PanelAppearance::menuOriginals() as $group => $originals) {
            if (!$originals) {
                continue;
            }

            $fields['_group_' . md5($group)] = ['type' => 'section', 'label' => $group, 'tab' => 'Textos del menú'];

            foreach ($originals as $i => $original) {
                $key = PanelAppearance::textKey($original);
                $fields["menu_texts[{$key}]"] = [
                    'label' => $original,
                    'placeholder' => $original,
                    'span' => $i % 2 ? 'right' : 'left',
                    'tab' => 'Textos del menú',
                ];
            }
        }

        return $fields;
    }
}
