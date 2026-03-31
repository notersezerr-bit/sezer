<?php
date_default_timezone_set('Europe/Istanbul'); // Türkiye saat dilimini ayarla
function time_elapsed_string($datetime) {
    date_default_timezone_set('Europe/Istanbul');
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => 'yıl',
        'm' => 'ay',
        'w' => 'hafta',
        'd' => 'gün',
        'h' => 'saat',
        'i' => 'dakika',
        's' => 'saniye',
    );

    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v;
        } else {
            unset($string[$k]);
        }
    }

    if (!$string) {
        return 'şimdi';
    }

    $string = array_slice($string, 0, 1);
    return implode(', ', $string) . ' önce';
} 