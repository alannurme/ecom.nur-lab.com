<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    protected $table = 'business_settings';

    protected $allowedFields = ['type', 'value', 'created_at', 'updated_at'];

    public function getSetting(string $type, $default = null)
    {
        $cacheKey = 'setting_' . md5($type);
        try {
            $cache = \Config\Services::cache();
            $cached = $cache->get($cacheKey);
            if (is_array($cached) && array_key_exists('found', $cached)) {
                return $cached['found'] ? $cached['value'] : $default;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        try {
            $setting = $this->where('type', $type)->first();
            $found = (bool) $setting;
            $val = $found ? $setting['value'] : null;
            if (isset($cache)) {
                try {
                    $cache->save($cacheKey, ['found' => $found, 'value' => $val], 300);
                } catch (\Throwable $e) {
                    // Ignore cache write errors
                }
            }
            return $found ? $val : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public function saveSetting(string $type, $value)
    {
        $existing = $this->where('type', $type)->first();
        $result = $existing
            ? $this->where('type', $type)->set(['value' => $value])->update()
            : $this->insert(['type' => $type, 'value' => $value]);

        try {
            $cache = \Config\Services::cache();
            $cache->delete('setting_' . md5($type));
            if ($type === 'home_slider_images') {
                $cache->delete('home_sliders');
            }
        } catch (\Throwable $e) {
            // Ignore cache delete errors
        }

        return $result;
    }

    public function getSliders(): array
    {
        try {
            $cache = \Config\Services::cache();
            $cached = $cache->get('home_sliders');
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        $sliderJson = $this->getSetting('home_slider_images');
        if (!$sliderJson) {
            return [];
        }

        $uploadIds = json_decode($sliderJson, true);
        if (empty($uploadIds) || !is_array($uploadIds)) {
            return [];
        }

        $db = \Config\Database::connect();
        $builder = $db->table('uploads');
        $query = $builder->whereIn('id', $uploadIds)->get();
        $rows = $query->getResultArray();

        if (isset($cache)) {
            try {
                $cache->save('home_sliders', $rows, 300);
            } catch (\Throwable $e) {
                // Ignore cache write errors
            }
        }

        return $rows;
    }
}
