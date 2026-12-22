<?php

namespace Config;

use CodeIgniter\Settings\Config\Settings as BaseSettings;

/**
 * Shield reads its options through the Settings library. Keep them in config
 * files only: a converted Laravel database already has an unrelated
 * `settings` table, and this app never changes settings at runtime.
 */
class Settings extends BaseSettings
{
    public $handlers = ['array'];
}
