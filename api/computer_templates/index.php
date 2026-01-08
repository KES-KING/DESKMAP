<?php

require_once __DIR__ . '/../helpers.php';
ensureAdmin();

$method = $_SERVER['REQUEST_METHOD'];
$index = isset($_GET['index']) ? (int) $_GET['index'] : null;

$filePath = realpath(__DIR__ . '/../../data');
if (!$filePath) {
    jsonResponse(['error' => 'Template dizini bulunamadi.'], 500);
}
$file = $filePath . DIRECTORY_SEPARATOR . 'computer_templates.json';

switch ($method) {
    case 'GET':
        jsonResponse(readTemplates($file));
        break;
    case 'POST':
        $payload = getJsonInput();
        createTemplate($file, $payload);
        break;
    case 'PUT':
        if ($index === null) {
            jsonResponse(['error' => 'Guncelleme icin index zorunlu'], 400);
        }
        $payload = getJsonInput();
        updateTemplate($file, $index, $payload);
        break;
    case 'DELETE':
        if ($index === null) {
            jsonResponse(['error' => 'Silme icin index zorunlu'], 400);
        }
        deleteTemplate($file, $index);
        break;
    default:
        jsonResponse(['error' => 'Yontem desteklenmiyor'], 405);
}

function readTemplates(string $file): array
{
    if (!file_exists($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return [];
    }
    $parsed = json_decode($raw, true);
    return is_array($parsed) ? array_values($parsed) : [];
}

function normalizeTemplateInput(array $data): array
{
    $fields = ['name', 'brand', 'model', 'cpu', 'ram', 'disk', 'os'];
    $normalized = [];
    foreach ($fields as $field) {
        $value = isset($data[$field]) ? trim((string) $data[$field]) : '';
        $normalized[$field] = $value;
    }
    return $normalized;
}

function createTemplate(string $file, array $data): void
{
    $template = normalizeTemplateInput($data);
    foreach ($template as $key => $value) {
        if ($value === '') {
            jsonResponse(['error' => sprintf('%s zorunlu', $key)], 400);
        }
    }

    $templates = readTemplates($file);
    $nameLower = toLower($template['name']);
    foreach ($templates as $existing) {
        $existingName = isset($existing['name']) ? trim((string) $existing['name']) : '';
        if ($existingName !== '' && toLower($existingName) === $nameLower) {
            jsonResponse(['error' => 'Bu isimde sablon zaten var.'], 409);
        }
    }

    $templates[] = $template;
    saveTemplates($file, $templates);
    jsonResponse($templates, 201);
}

function deleteTemplate(string $file, int $index): void
{
    $templates = readTemplates($file);
    if ($index < 0 || $index >= count($templates)) {
        jsonResponse(['error' => 'Sablon bulunamadi'], 404);
    }
    array_splice($templates, $index, 1);
    saveTemplates($file, $templates);
    jsonResponse($templates);
}

function updateTemplate(string $file, int $index, array $data): void
{
    $template = normalizeTemplateInput($data);
    foreach ($template as $key => $value) {
        if ($value === '') {
            jsonResponse(['error' => sprintf('%s zorunlu', $key)], 400);
        }
    }

    $templates = readTemplates($file);
    if ($index < 0 || $index >= count($templates)) {
        jsonResponse(['error' => 'Sablon bulunamadi'], 404);
    }

    $nameLower = toLower($template['name']);
    foreach ($templates as $i => $existing) {
        if ($i === $index) {
            continue;
        }
        $existingName = isset($existing['name']) ? trim((string) $existing['name']) : '';
        if ($existingName !== '' && toLower($existingName) === $nameLower) {
            jsonResponse(['error' => 'Bu isimde sablon zaten var.'], 409);
        }
    }

    $templates[$index] = $template;
    saveTemplates($file, $templates);
    jsonResponse(array_values($templates));
}

function toLower(string $value): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($value, 'UTF-8');
    }
    return strtolower($value);
}

function saveTemplates(string $file, array $templates): void
{
    $json = json_encode(
        array_values($templates),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
    );
    if ($json === false) {
        jsonResponse(['error' => 'Sablon JSON olusturulamadi.'], 500);
    }
    $json .= "\n";
    if (file_put_contents($file, $json, LOCK_EX) === false) {
        jsonResponse(['error' => 'Sablon dosyasi yazilamadi.'], 500);
    }
}
