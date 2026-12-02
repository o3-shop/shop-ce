<?php

namespace CompatFixture\Override;

class Email extends Email_parent
{
    protected $language = [];

    public function setLanguage($langcode = 'en', $lang_path = '')
    {
        return true;
    }
}
