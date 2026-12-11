<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The AI assistant's image analysis sent the AI service a link to the uploaded file in this
 * server's storage. The service has to download that link itself, so it failed wherever this server
 * isn't reachable from the internet (a local machine, a private network, private storage). The image
 * now travels inside the request as a data URL. The AI service is faked; nothing leaves the machine.
 */
class AiImageAnalysisInlineImageTest extends TestCase
{
    public function test_the_image_is_sent_inline_and_nothing_is_stored(): void
    {
        $admin = Admin::find(1) ?? $this->markTestSkipped('admin id 1 must exist');
        if (! \Illuminate\Support\Facades\Route::has('admin.product.analyze-image-auto-fill')) {
            $this->markTestSkipped('the AI module routes are not registered');
        }

        config(['openai.api_key' => 'sk-test-fake']);
        Storage::fake('public');
        Storage::fake('s3');
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => '{"title":"Napa 500 mg Tablet"}']]]])]);

        $this->actingAs($admin, 'admin')
            ->withSession(['login_remember_token' => $admin->login_remember_token])
            ->post(route('admin.product.analyze-image-auto-fill'), [
                'image' => UploadedFile::fake()->image('napa.jpg', 200, 200),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        Http::assertSent(function (HttpRequest $request) {
            $url = (string) data_get($request->data(), 'messages.0.content.1.image_url.url');

            return str_starts_with($url, 'data:image/') && str_contains($url, ';base64,');
        });

        $this->assertSame([], Storage::disk('public')->allFiles('product/ai_product_image'), 'no temporary upload is written');
        $this->assertSame([], Storage::disk('s3')->allFiles('product/ai_product_image'));
    }
}
