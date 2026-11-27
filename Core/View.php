<?php

namespace Core;
use Twig\Extra\Intl\IntlExtension;
/**
 * View
 *
 * PHP version 8.3
 */
class View
{

    /**
     * Render a view file
     *
     * @param string $view  The view file
     * @param array $args  Associative array of data to display in the view (optional)
     *
     * @return void
     */
    public static function render($view, $args = [])
    {
        extract($args, EXTR_SKIP);

        $file = dirname(__DIR__) . "/App/Views/$view";  // relative to Core directory

        if (is_readable($file)) {
            require $file;
        } else {
            throw new \Exception("$file not found");
        }
    }

    /**
     * Shared Twig environment.
     * @return \Twig\Environment
     */
    private static function twig(): \Twig\Environment
    {
        static $twig = null;

        if ($twig === null) {
            $loader = new \Twig\Loader\FilesystemLoader(dirname(__DIR__) . '/App/Views');
            $twig = new \Twig\Environment($loader);
            $twig->addExtension(new IntlExtension());
            $twig->addGlobal('app_name', \App\Config::APP_NAME);
        }
        return $twig;
    }

    /**
     * Render a view template using Twig
     *
     * @param string $template  The template file
     * @param array $args  Associative array of data to display in the view (optional)
     *
     * @return void
     */
    public static function renderTemplate($template, $args = [], $functions = [])
    {
        $twig = self::twig();
        if(count($functions) > 0){
            foreach($functions as $function){
                $twig->addFunction(new \Twig\TwigFunction($function['name'], $function['function']));
            }
        }
        //Add Absolute URL on assets as links, css, js and etc
        $args['server_name'] = $_SERVER['SERVER_NAME'] ?? '';
        if(array_key_exists("controller", $args)) {
            $args['controller'] = ucfirst($args['controller']);
        }
        echo $twig->render($template, $args);
    }

    /**
     * Render a Twig template and return the output (e.g. e-mail bodies).
     *
     * @param string $template
     * @param array $args
     * @return string
     */
    public static function fetchTemplate(string $template, array $args = []): string
    {
        return self::twig()->render($template, $args);
    }
}
