<?php

require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Auth.php';

function db(): PDO
{
    return Database::getConnection();
}

function jsonResponse($data = null, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    if ($data !== null) {
        echo json_encode($data);
    }
    exit;
}

function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    $parsed = json_decode($raw, true);
    return is_array($parsed) ? $parsed : [];
}

function ensureLoggedIn(): void
{
    Auth::start();
    if (!Auth::isLoggedIn()) {
        jsonResponse(['error' => 'Oturum acmaniz gerekli.'], 401);
    }
}

function getUserRole(): string
{
    ensureLoggedIn();
    return Auth::role();
}

function ensureAdmin(): void
{
    ensureLoggedIn();
    if (Auth::role() !== 'admin') {
        jsonResponse(['error' => 'Yalnizca IT yetkilileri bu islemi yapabilir.'], 403);
    }
}
