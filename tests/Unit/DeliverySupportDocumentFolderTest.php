<?php

namespace Tests\Unit;

use App\Http\Controllers\Delivery\DeliverySupportDocumentController;
use App\Models\DeliverySupport;
use App\Models\DeliverySupportDocument;
use App\Models\DeliverySupportDocumentFolder as Folder;
use App\Services\SupportDocumentFolderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Folder dokumen Delivery Support (section Support Documents): folder bawaan
 * 01. Administrasi dan 02. Deliverable, nomor dan nama yang bisa diubah, serta
 * aturan hapus folder.
 *
 * SQLite in-memory (phpunit.xml). Panggilan OneDrive diganti Http::fake atau
 * OneDriveService tiruan.
 */
class DeliverySupportDocumentFolderTest extends TestCase
{
    private DeliverySupportDocumentController $c;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(['access_token' => 't', 'id' => 'fake-id', 'value' => []], 200)]);

        Schema::create('delivery_support', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->unsignedBigInteger('client_id')->nullable();
            $t->string('onedrive_folder_id')->nullable();
            $t->string('onedrive_deliverable_folder_id')->nullable();
            $t->string('onedrive_deliverable_folder_url')->nullable();
            $t->timestamps();
        });
        Schema::create('delivery_support_documents', function ($t) {
            $t->id();
            $t->unsignedBigInteger('delivery_support_id');
            $t->string('document_name');
            $t->string('link_document')->nullable();
            $t->string('document_type', 100)->default('Others');
            $t->timestamps();
        });

        DB::table('delivery_support')->insert([
            ['id' => 1, 'name' => 'ATS A', 'onedrive_deliverable_folder_id' => 'dlv-old'],
            ['id' => 2, 'name' => 'ATS B', 'onedrive_deliverable_folder_id' => null],
        ]);
        DB::table('delivery_support_documents')->insert([
            'delivery_support_id' => 1, 'document_name' => 'Old', 'document_type' => 'Others',
        ]);

        (require database_path('migrations/2026_12_10_000002_create_delivery_support_document_folders_table.php'))->up();

        $this->c = new DeliverySupportDocumentController();
    }

    private function support(int $id = 1): DeliverySupport
    {
        return DeliverySupport::findOrFail($id);
    }

    private function req(array $data): Request
    {
        $r = Request::create('/x', 'POST', $data);
        $r->headers->set('Accept', 'application/json');
        return $r;
    }

    private function addFolder(int $number, string $name, int $supportId = 1): array
    {
        return $this->c->storeFolder($this->req(['number' => $number, 'name' => $name]), $this->support($supportId))->getData(true);
    }

    public function test_migration_creates_default_folders_and_files_old_documents_under_administrasi(): void
    {
        $names = Folder::where('delivery_support_id', 1)->ordered()->get()->map->display_name->all();
        $this->assertSame(['01. Administrasi', '02. Deliverable'], $names);
        $this->assertSame(2, Folder::where('delivery_support_id', 2)->count());
        $this->assertSame('01. Administrasi', DeliverySupportDocument::first()->folder->display_name);
    }

    public function test_deliverable_folder_is_linked_to_the_existing_customer_deliverable_folder(): void
    {
        $deliverable = Folder::where('delivery_support_id', 1)->where('number', 2)->first();
        $this->assertTrue($deliverable->is_deliverable);
        $this->assertSame('dlv-old', $deliverable->onedrive_folder_id);
        $this->assertFalse(Folder::where('delivery_support_id', 1)->where('number', 1)->first()->is_deliverable);
    }

    public function test_ensure_defaults_is_idempotent_and_does_not_bring_back_a_deleted_default(): void
    {
        DB::table('delivery_support_documents')->insert(['delivery_support_id' => 2, 'document_name' => 'New', 'document_type' => 'Others']);

        Folder::ensureDefaults($this->support(2));
        Folder::ensureDefaults($this->support(2));
        $this->assertSame(2, Folder::where('delivery_support_id', 2)->count());
        $this->assertSame(0, DeliverySupportDocument::whereNull('folder_id')->count());

        // Folder 02 dihapus user: tidak dibuat ulang selama masih ada folder lain.
        Folder::where('delivery_support_id', 2)->where('number', 2)->delete();
        Folder::ensureDefaults($this->support(2));
        $this->assertSame(1, Folder::where('delivery_support_id', 2)->count());
    }

    public function test_user_chooses_the_number_of_a_new_folder(): void
    {
        $this->assertSame('07. Change Request', $this->addFolder(7, '  Change Request ')['folder']['display_name']);
        $this->assertSame('03. Add', $this->addFolder(3, 'Add')['folder']['display_name']);

        // Penomoran per support: nomor 7 masih bebas di support lain.
        $this->assertSame('07. Change Request', $this->addFolder(7, 'Change Request', 2)['folder']['display_name']);

        // Urut berdasarkan nomor.
        $this->assertSame(
            ['01. Administrasi', '02. Deliverable', '03. Add', '07. Change Request'],
            Folder::where('delivery_support_id', 1)->ordered()->get()->map->display_name->all()
        );
    }

    public function test_folder_number_and_name_rules(): void
    {
        $this->addFolder(3, 'Add');

        $bad = [
            [3, 'Other'],          // nomor sudah dipakai
            [1, 'Other'],          // nomor bawaan sudah dipakai
            [4, 'add'],            // nama sama (huruf besar/kecil tidak dibedakan)
            [4, 'Administrasi'],   // nama sama dengan folder bawaan
            [4, '12. Numbered'],   // nama diawali nomor
            [4, 'a/b'],            // karakter terlarang
            [4, ''],               // kosong
            [0, 'Zero'],           // di bawah rentang
            [100, 'Hundred'],      // di atas rentang
        ];
        foreach ($bad as [$number, $name]) {
            try {
                $this->addFolder($number, $name);
                $this->fail("Number {$number} and name '{$name}' should be rejected");
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_default_folders_can_be_renamed_and_renumbered(): void
    {
        $admin = Folder::where('delivery_support_id', 1)->where('number', 1)->first();

        $r = $this->c->updateFolder($this->req(['number' => 5, 'name' => 'Admin Docs']), $this->support(), $admin)->getData(true);

        $this->assertTrue($r['success']);
        $this->assertSame('05. Admin Docs', $r['folder']['display_name']);
        $this->assertSame('05. Admin Docs', $admin->fresh()->display_name);
    }

    public function test_renumbering_to_a_taken_number_is_rejected_but_keeping_own_number_is_fine(): void
    {
        $admin = Folder::where('delivery_support_id', 1)->where('number', 1)->first();

        $this->assertTrue($this->c->updateFolder($this->req(['number' => 1, 'name' => 'Administration']), $this->support(), $admin)->getData(true)['success']);

        $this->expectException(ValidationException::class);
        $this->c->updateFolder($this->req(['number' => 2, 'name' => 'Administration']), $this->support(), $admin);
    }

    public function test_folder_can_be_deleted_only_when_empty(): void
    {
        $id     = $this->addFolder(3, 'Add')['folder']['id'];
        $folder = Folder::find($id);

        $doc = $this->support()->documents()->create(['folder_id' => $id, 'document_name' => 'x', 'document_type' => 'Others']);
        $this->assertSame(422, $this->c->destroyFolder($this->support(), $folder->fresh())->getStatusCode());

        $doc->delete();
        $this->assertSame(200, $this->c->destroyFolder($this->support(), $folder->fresh())->getStatusCode());
        $this->assertNull(Folder::find($id));
    }

    public function test_folder_of_another_support_is_rejected(): void
    {
        $foreign = Folder::where('delivery_support_id', 2)->first();

        $this->expectException(NotFoundHttpException::class);
        $this->c->destroyFolder($this->support(1), $foreign);
    }

    public function test_upload_cannot_target_a_folder_of_another_support_or_an_unknown_type(): void
    {
        $foreign = Folder::where('delivery_support_id', 2)->first();
        $own     = Folder::where('delivery_support_id', 1)->first();
        $payload = ['onedrive_item_id' => 'item', 'filename' => 'a.pdf', 'document_type' => 'Others'];

        try {
            $this->c->finalizeUpload($this->req($payload + ['folder_id' => $foreign->id]), $this->support(1));
            $this->fail('A folder of another support should be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('folder_id', $e->errors());
        }

        try {
            $this->c->finalizeUpload($this->req(['document_type' => 'Secret'] + $payload + ['folder_id' => $own->id]), $this->support(1));
            $this->fail('An unknown document type should be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document_type', $e->errors());
        }
    }

    public function test_document_of_another_support_cannot_be_deleted(): void
    {
        $doc = DeliverySupportDocument::first();

        $this->expectException(NotFoundHttpException::class);
        $this->c->destroyDocument($this->support(2), $doc);
    }

    /** OneDrive tiruan: mencatat pembuatan, rename, dan penghapusan. */
    private function fakeOneDrive(array $children, array $existing, int $childCount = 0): \App\Services\OneDriveService
    {
        return new class($children, $existing, $childCount) extends \App\Services\OneDriveService {
            public array $created = [];
            public array $renamed = [];
            public array $deleted = [];
            public function __construct(public array $children, public array $existing, public int $childCount) {}
            public function itemExists(string $itemId): bool { return in_array($itemId, $this->existing, true); }
            public function listSubFoldersByParentId(string $parentFolderId): array { return $this->children[$parentFolderId] ?? []; }
            public function findOrCreateSubFolderById(string $parentFolderId, string $folderName): string
            {
                foreach ($this->listSubFoldersByParentId($parentFolderId) as $c) {
                    if (mb_strtolower($c['name']) === mb_strtolower($folderName)) return $c['id'];
                }
                $id = 'new-' . count($this->created);
                $this->created[] = [$parentFolderId, $folderName];
                $this->existing[] = $id;
                return $id;
            }
            public function renameItem(string $itemId, string $newName): void { $this->renamed[] = [$itemId, $newName]; }
            public function getItem(string $itemId, string $select = 'id,name,eTag,webUrl'): array { return ['id' => $itemId, 'folder' => ['childCount' => $this->childCount]]; }
            public function deleteItem(string $itemId): void { $this->deleted[] = $itemId; }
        };
    }

    public function test_regular_folder_is_created_inside_the_support_folder_in_onedrive(): void
    {
        DB::table('delivery_support')->where('id', 1)->update(['onedrive_folder_id' => 'root']);
        $od = $this->fakeOneDrive([], ['root']);

        $folder = Folder::where('delivery_support_id', 1)->where('number', 1)->first();
        $id     = (new SupportDocumentFolderService($od))->ensureOneDriveFolder($folder, $this->support());

        $this->assertSame('new-0', $id);
        $this->assertSame([['root', '01. Administrasi']], $od->created);
        $this->assertSame('new-0', $folder->fresh()->onedrive_folder_id);
    }

    public function test_deliverable_folder_uses_the_existing_deliverable_folder_and_is_never_renamed_or_deleted_in_onedrive(): void
    {
        $od      = $this->fakeOneDrive([], ['dlv-old']);
        $service = new SupportDocumentFolderService($od);
        $folder  = Folder::where('delivery_support_id', 1)->where('number', 2)->first();

        $this->assertSame('dlv-old', $service->ensureOneDriveFolder($folder, $this->support()));
        $this->assertSame([], $od->created);

        $folder->name = 'Customer Files';
        $service->renameOneDriveFolder($folder);
        $this->assertSame([], $od->renamed);

        $this->assertTrue($service->deleteOneDriveFolderIfEmpty($folder));
        $this->assertSame([], $od->deleted);
    }

    public function test_regular_folder_is_renamed_and_deleted_in_onedrive_only_when_empty(): void
    {
        DB::table('delivery_support_document_folders')->where('delivery_support_id', 1)->where('number', 1)->update(['onedrive_folder_id' => 'sub-1']);
        $folder = Folder::where('delivery_support_id', 1)->where('number', 1)->first();

        $od = $this->fakeOneDrive([], ['sub-1']);
        $service = new SupportDocumentFolderService($od);

        $folder->name = 'Admin';
        $service->renameOneDriveFolder($folder);
        $this->assertSame([['sub-1', '01. Admin']], $od->renamed);

        $this->assertTrue($service->deleteOneDriveFolderIfEmpty($folder));
        $this->assertSame(['sub-1'], $od->deleted);

        $busy = $this->fakeOneDrive([], ['sub-1'], 3);
        $this->assertFalse((new SupportDocumentFolderService($busy))->deleteOneDriveFolderIfEmpty($folder));
        $this->assertSame([], $busy->deleted);
    }
    public function test_document_actions_only_use_post_because_of_the_production_waf(): void
    {
        $view = file_get_contents(resource_path('views/delivery/support/list/partials/support-documents.blade.php'));
        $this->assertDoesNotMatchRegularExpression("/'(PATCH|DELETE)'/", $view);

        foreach (['document-folders/1', 'document-folders/1/delete', 'documents/1/delete'] as $path) {
            $route = \Illuminate\Support\Facades\Route::getRoutes()
                ->match(\Illuminate\Http\Request::create("/delivery/support/1/{$path}", 'POST'));
            $this->assertStringContainsString('DeliverySupportDocumentController@', $route->getActionName());
        }
    }

}
