<?php

/**
 * Router script for PHP's built-in web server, acting as a fake Sentry envelope endpoint.
 * Every request is appended as JSON line, gzip bodies decoded, to the file named in SENTRY_ASYNC_CAPTURE_FILE.
 */

declare(strict_types=1);

$captureFile = (string)getenv('SENTRY_ASYNC_CAPTURE_FILE');
$contentEncoding = $_SERVER['HTTP_CONTENT_ENCODING'] ?? '';
$body = (string)file_get_contents('php://input');
if ($contentEncoding === 'gzip') {
    $body = (string)gzdecode($body);
}

file_put_contents(
    $captureFile,
    json_encode(
        [
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'uri' => $_SERVER['REQUEST_URI'] ?? '',
            'contentType' => $_SERVER['CONTENT_TYPE'] ?? '',
            'contentEncoding' => $contentEncoding,
            'body' => $body,
        ],
        JSON_THROW_ON_ERROR
    ) . "\n",
    FILE_APPEND
);

http_response_code(200);
