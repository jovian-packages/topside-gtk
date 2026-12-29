<?php

return [
    /*
    |----------------------------------------------------------------------
    | Color Scheme
    |----------------------------------------------------------------------
    |
    | 'auto' follows the system's light or dark appearance. 'light' and
    | 'dark' hold the application to one, whatever the system chose.
    |
    | Supported: "auto", "light", "dark"
    |
    */
    'color_scheme' => env('GTK_COLOR_SCHEME', 'auto'),

    /*
    |----------------------------------------------------------------------
    | Media
    |----------------------------------------------------------------------
    |
    | What plays the video and audio widgets. 'gtk' is GTK's own media
    | module, which not every system's GTK comes with. 'player' is the
    | driver config/media.php names as its player. 'auto' is GTK's own
    | where it has one, and the player where it does not.
    |
    | Supported: "auto", "gtk", "player"
    |
    */
    'media' => env('GTK_MEDIA_LIBRARY', 'auto'),

    /*
    |----------------------------------------------------------------------
    | Stylesheet
    |----------------------------------------------------------------------
    |
    | A file of GTK's CSS the application's widgets are drawn with, over the
    | theme the person has. A widget's own style in a view is over both.
    | Null leaves every widget as the theme has it.
    |
    */
    'stylesheet' => null,
];
