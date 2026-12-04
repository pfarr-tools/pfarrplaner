<?php

/**
 * Psalm-Stubs für Laravel-spezifische Taint-Quellen und -Senken.
 *
 * Diese Stubs ergänzen die eingebaute Taint-Analyse um die Punkte, an denen
 * Nutzereingaben in der Laravel-Anwendung ankommen und an denen sie in
 * datei-, prozess- oder datenbankrelevante Operationen fließen.
 */

namespace Illuminate\Http {
    class Request
    {
        /**
         * @psalm-taint-source input
         *
         * @param  mixed  $key
         * @param  mixed  $default
         * @return mixed
         */
        public function input($key = null, $default = null) {}

        /**
         * @psalm-taint-source input
         *
         * @param  mixed  $key
         * @param  mixed  $default
         * @return mixed
         */
        public function query($key = null, $default = null) {}

        /**
         * @psalm-taint-source input
         *
         * @param  mixed  $key
         * @param  mixed  $default
         * @return mixed
         */
        public function post($key = null, $default = null) {}
    }
}

namespace Illuminate\Support\Facades {
    class Storage
    {
        /**
         * @psalm-taint-sink file $path
         * @psalm-taint-sink file $contents
         *
         * @param  mixed  $path
         * @param  mixed  $contents
         * @param  mixed  $options
         * @return mixed
         */
        public static function put($path, $contents, $options = []) {}
    }

    class File
    {
        /**
         * @psalm-taint-sink file $path
         * @psalm-taint-sink file $contents
         *
         * @param  mixed  $path
         * @param  mixed  $contents
         * @param  mixed  $lock
         * @return mixed
         */
        public static function put($path, $contents, $lock = false) {}
    }

    class DB
    {
        /**
         * @psalm-taint-sink sql $expression
         *
         * @param  mixed  $expression
         * @return mixed
         */
        public static function raw($expression) {}
    }
}
