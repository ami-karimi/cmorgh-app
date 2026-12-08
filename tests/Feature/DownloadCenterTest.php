<?php

namespace Tests\Feature;

use App\Livewire\Admin\DownloadCenter;
use App\Livewire\User\DownloadLibrary;
use App\Models\DownloadCategory;
use App\Models\DownloadItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DownloadCenterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('role'); $t->timestamps(); });
        (require database_path('migrations/2026_11_16_000007_create_download_center_tables.php'))->up();
        Storage::fake('local');
        Storage::fake('public');
        Cache::put('site_setting_SITE_TITLE', 'آزمایشی');
        Cache::put('site_setting_SITE_LOGO', '');
    }

    private function item(array $attributes = []): DownloadItem
    {
        $category = DownloadCategory::create(['name'=>'Android', 'slug'=>'android']);
        Storage::disk('local')->put('downloads/files/test.txt', 'sample content');
        return DownloadItem::create($attributes + [
            'category_id'=>$category->id, 'title'=>'Sample App', 'slug'=>'sample-app',
            'file_path'=>'downloads/files/test.txt', 'file_name'=>'test.txt', 'file_size'=>14,
            'description'=>'<script>alert(1)</script>',
        ]);
    }

    public function test_download_streams_file_and_increments_counter(): void
    {
        $item = $this->item();
        $this->get(route('downloads.file', $item->slug))->assertOk()->assertHeader('content-type', 'application/octet-stream');
        $this->assertSame(1, (int) $item->fresh()->downloads);
    }

    public function test_hidden_item_and_inactive_category_cannot_be_downloaded(): void
    {
        $item = $this->item(['is_published'=>false]);
        $this->get(route('downloads.file', $item->slug))->assertNotFound();
        $item->update(['is_published'=>true]);
        $item->category->update(['is_active'=>false]);
        $this->get(route('downloads.file', $item->slug))->assertNotFound();
        $this->assertSame(0, (int) $item->fresh()->downloads);
    }

    public function test_missing_file_is_not_counted_as_download(): void
    {
        $item = $this->item(['file_path'=>'downloads/files/missing.zip']);
        $this->get(route('downloads.file', $item->slug))->assertNotFound();
        $this->assertSame(0, (int) $item->fresh()->downloads);
    }

    public function test_detail_escapes_description_and_library_filters_items(): void
    {
        $item = $this->item();
        $this->get(route('downloads.show', $item->slug))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        Livewire::test(DownloadLibrary::class)->assertSee('Sample App')->set('search', 'does-not-exist')->assertDontSee('Sample App');
        $item->update(['is_published'=>false]);
        Livewire::test(DownloadLibrary::class)->assertDontSee('Sample App');
    }

    public function test_customer_cannot_use_admin_component(): void
    {
        $user = User::withoutEvents(fn () => User::create(['role'=>'customer']));
        Livewire::actingAs($user)->test(DownloadCenter::class)->assertForbidden();
    }

    public function test_same_disk_upload_reads_metadata_before_temporary_file_is_moved(): void
    {
        $admin = User::withoutEvents(fn () => User::create(['role' => 'admin']));
        $this->actingAs($admin);
        $category = DownloadCategory::create(['name' => 'Android', 'slug' => 'android']);
        $filename = \Livewire\Features\SupportFileUploads\TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded(
            UploadedFile::fake()->create('client.apk', 1)
        );
        $temporaryPath = 'livewire-tmp/'.$filename;
        // No fake metadata sidecar: getSize() must read the actual source file.
        Storage::disk('local')->put($temporaryPath, 'actual uploaded APK content');
        $component = app(DownloadCenter::class);
        $component->title = 'Android Client';
        $component->category_id = $category->id;
        $component->file = new \Livewire\Features\SupportFileUploads\TemporaryUploadedFile($filename, 'local');
        $component->saveItem();

        $item = DownloadItem::firstOrFail();
        $this->assertSame('client.apk', $item->file_name);
        $this->assertSame(strlen('actual uploaded APK content'), (int) $item->file_size);
        Storage::disk('local')->assertExists($item->file_path);
        Storage::disk('local')->assertMissing($temporaryPath);
    }

    public function test_missing_temporary_file_does_not_crash_save_or_render(): void
    {
        $component = app(DownloadCenter::class);
        $component->title = 'Preserve my form';
        $component->modal = true;
        $component->file = new \Livewire\Features\SupportFileUploads\TemporaryUploadedFile('missing.apk', 'local');
        $component->saveItem();
        $this->assertNull($component->file);
        $this->assertTrue($component->getErrorBag()->has('file'));
        $this->assertSame('Preserve my form', $component->title);
        $this->assertSame(0, DownloadItem::count());

        $component->file = new \Livewire\Features\SupportFileUploads\TemporaryUploadedFile('missing-again.apk', 'local');
        $component->cover = new \Livewire\Features\SupportFileUploads\TemporaryUploadedFile('missing-cover.png', 'local');
        $view = $component->render();
        $this->assertNull($view->getData()['uploadedFileInfo']);
        $this->assertNull($view->getData()['uploadedCoverInfo']);
        // Direct component invocation needs the public props Livewire normally injects.
        $view->with(get_object_vars($component))->with('errors', (new \Illuminate\Support\ViewErrorBag)->put('default', $component->getErrorBag()))->render();
        $this->assertNull($component->file);
        $this->assertNull($component->cover);
    }

    public function test_large_upload_and_cover_are_stored_with_metadata(): void
    {
        $admin = User::withoutEvents(fn () => User::create(['role'=>'admin']));
        $category = DownloadCategory::create(['name'=>'Apps', 'slug'=>'apps']);
        Livewire::actingAs($admin)->test(DownloadCenter::class)
            ->call('openCreate')->set('title', 'Large App')->set('category_id', $category->id)
            ->set('description', 'Full installation guide')->set('version', '2.0')->set('platform', 'Android')
            ->set('file', UploadedFile::fake()->create('app.zip', 13000, 'application/zip'))
            ->set('cover', UploadedFile::fake()->image('cover.png', 200, 200))
            ->call('saveItem')->assertHasNoErrors()->assertSet('modal', false);
        $item = DownloadItem::firstOrFail();
        $this->assertSame('app.zip', $item->file_name);
        $this->assertSame('Full installation guide', $item->description);
        Storage::disk('local')->assertExists($item->file_path);
        Storage::disk('public')->assertExists($item->cover_path);
    }

    public function test_missing_or_unsupported_upload_is_not_saved(): void
    {
        $admin = User::withoutEvents(fn () => User::create(['role'=>'admin']));
        $category = DownloadCategory::create(['name'=>'Apps', 'slug'=>'apps']);
        $component = Livewire::actingAs($admin)->test(DownloadCenter::class)
            ->call('openCreate')->set('title', 'Bad App')->set('category_id', $category->id)
            ->call('saveItem')->assertHasErrors(['file'=>'required']);
        $component->set('file', UploadedFile::fake()->create('script.php', 1, 'text/plain'))
            ->call('saveItem')->assertHasErrors(['file'=>'extensions']);
        $this->assertSame(0, DownloadItem::count());
    }

    public function test_admin_upload_and_metadata_edit_preserve_private_file(): void
    {
        $admin = User::withoutEvents(fn () => User::create(['role'=>'admin']));
        $category = DownloadCategory::create(['name'=>'Tools', 'slug'=>'tools']);
        $component = Livewire::actingAs($admin)->test(DownloadCenter::class)
            ->call('openCreate')->set('title','Tool')->set('category_id',$category->id)
            ->set('short_description',str_repeat('a',400))
            ->set('file',UploadedFile::fake()->create('tool.zip',5,'application/zip'))
            ->call('saveItem')->assertHasNoErrors();
        $item = DownloadItem::firstOrFail();
        Storage::disk('local')->assertExists($item->file_path);
        Storage::disk('public')->assertMissing($item->file_path);
        $path = $item->file_path;
        $component->call('edit',$item->id)->set('title','Updated Tool')->call('saveItem')->assertHasNoErrors();
        $this->assertSame($path,$item->fresh()->file_path);
        Storage::disk('local')->assertExists($path);
    }
}
