<?php

namespace Tests\Unit;

use Tests\TestCase;

/** Filter checklist di daftar Project dan Delivery Support: tiap kolom punya opsi dan data baris. */
class DeliveryListChecklistFilterTest extends TestCase
{
    public function test_project_list_columns_have_a_checklist_and_row_data(): void
    {
        $this->assertChecklists('delivery/project/projects/index', 'proj', 'project-row',
            ['lastupdate', 'io', 'customer', 'contract', 'type', 'name', 'ae', 'owner', 'pm', 'pct', 'method', 'category', 'status']);
    }

    public function test_support_list_columns_have_a_checklist_and_row_data(): void
    {
        $this->assertChecklists('delivery/support/list/index', 'sup', 'support-row',
            ['client', 'name', 'type', 'io', 'bucket', 'timeline', 'method']);
    }

    private function assertChecklists(string $view, string $prefix, string $rowClass, array $keys): void
    {
        $source = file_get_contents(resource_path("views/{$view}.blade.php"));
        $row    = substr($source, strpos($source, "<tr class=\"{$rowClass}"), 3000);
        $row    = substr($row, 0, strpos($row, '<td'));
        preg_match('/' . strtoupper($prefix) . '_CHECK_FILTERS = \[(.*?)\];/', $source, $list);

        foreach ($keys as $key) {
            $this->assertStringContainsString("{$prefix}-checklist', ['key' => '{$key}'", $source, "checklist {$key}");
            $this->assertStringContainsString("id=\"{$prefix}-panel-{$key}\"", $source, "panel {$key}");
            $this->assertStringContainsString("data-{$key}=", $row, "data baris {$key}");
            $this->assertStringContainsString("'{$key}'", $list[1], "daftar filter {$key}");
        }
    }
}
