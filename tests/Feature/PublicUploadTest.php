<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PublicUpload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Profile photo / logo upload: saved under public/uploads, and a folder the server cannot write gives a clear message. */
class PublicUploadTest extends TestCase
{
    use DatabaseTransactions;

    private array $made = [];

    protected function tearDown(): void
    {
        foreach ($this->made as $path) {
            if (is_dir($path)) {
                @chmod($path, 0775);
                array_map('unlink', glob($path . '/*') ?: []);
                @rmdir($path);
            } elseif (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_profile_photo_is_saved(): void
    {
        $user = User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
        $this->actingAs($user);

        $this->put(route('profile.update'), [
            'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
            'avatar' => UploadedFile::fake()->image('me.jpeg', 40, 40),
        ], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertOk();

        $path = $user->fresh()->avatar_path;
        $this->assertStringStartsWith('uploads/profiles/avatar-' . $user->id . '-', $path);
        $this->made[] = public_path($path);
        $this->assertFileExists(public_path($path));
    }

    public function test_a_folder_the_server_cannot_write_gives_a_message_not_server_error(): void
    {
        $folder = 'upload-test-' . uniqid();
        $directory = public_path('uploads/' . $folder);
        mkdir($directory, 0775);
        $this->made[] = $directory;
        chmod($directory, 0555);
        if (is_writable($directory)) {
            $this->markTestSkipped('Running as a user who can write anywhere.');
        }

        try {
            PublicUpload::image(UploadedFile::fake()->image('me.png', 10, 10), $folder, 'avatar-1', 'avatar');
            $this->fail('Expected a validation message');
        } catch (ValidationException $e) {
            $this->assertSame([__('messages.upload.not_saved')], $e->errors()['avatar']);
        }
    }
}
