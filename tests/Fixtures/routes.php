<?php

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use React\Promise\Promise;

use function React\Async\await;
use function React\Async\delay;

Route::any('request', fn (Request $request) => [
    'method' => $request->method(),
    'query' => $request->query(),
    'input' => $request->json()->all() ?: $request->post(),
    'header' => $request->header('X-Laracord'),
]);

Route::post('upload', fn (Request $request) => collect($request->allFiles())->flatten()->map(fn (UploadedFile $file) => [
    'name' => $file->getClientOriginalName(),
    'contents' => $file->getContent(),
    'valid' => $file->isValid(),
    'path' => $file->getPathname(),
]));

Route::get('zero', fn () => '0');

Route::get('stream', fn () => response()->stream(function () {
    echo 'Hello';

    ob_flush();

    echo ' world';
}));

Route::get('download', fn () => response()->download(public_path('hello world.txt')));

Route::get('abort/{code}', fn (string $code) => abort($code));

Route::get('error', fn () => throw new Error('Route exploded'));

Route::get('slow', function () {
    delay(0.05);

    return request('name');
});

Route::get('never', fn () => await(new Promise(fn () => null)));
