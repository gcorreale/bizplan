<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleStr) {
            $value = $data[$field] ?? null;
            $string = is_string($value) ? trim($value) : $value;
            foreach (explode('|', $ruleStr) as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                if ($name === 'required' && ($string === null || $string === '')) {
                    $errors[$field] = 'Campo obbligatorio.';
                    break;
                }
                if (($string === null || $string === '') && $name !== 'required') {
                    continue;
                }
                if ($name === 'email' && !filter_var((string) $string, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field] = 'Indirizzo email non valido.';
                    break;
                }
                if ($name === 'min' && is_string($string) && strlen($string) < (int) $param) {
                    $errors[$field] = 'Minimo ' . $param . ' caratteri.';
                    break;
                }
                if ($name === 'max' && is_string($string) && strlen($string) > (int) $param) {
                    $errors[$field] = 'Massimo ' . $param . ' caratteri.';
                    break;
                }
                if ($name === 'numeric' && !is_numeric($string)) {
                    $errors[$field] = 'Deve essere un numero.';
                    break;
                }
                if ($name === 'confirmed') {
                    $other = $data[$field . '_confirmation'] ?? null;
                    if ($string !== $other) {
                        $errors[$field] = 'La conferma non coincide.';
                        break;
                    }
                }
                if ($name === 'in' && $param !== null) {
                    $allowed = explode(',', $param);
                    if (!in_array((string) $string, $allowed, true)) {
                        $errors[$field] = 'Valore non consentito.';
                        break;
                    }
                }
            }
        }
        return $errors;
    }

    public static function fail(Request $request, array $errors): never
    {
        Session::flash('errors', $errors);
        Session::flash('old', $request->all());
        Session::flash('error', 'Controlla i campi evidenziati.');
        $back = $_SERVER['HTTP_REFERER'] ?? '/';
        Response::redirect($back);
    }
}
