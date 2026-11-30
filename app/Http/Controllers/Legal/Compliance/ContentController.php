<?php

namespace App\Http\Controllers\Legal\Compliance;

use App\Models\Compliance\ComplianceArticle;
use App\Models\Compliance\ComplianceSession;
use App\Services\Compliance\ComplianceCatalog;
use Illuminate\Http\Request;

/**
 * Legal → Compliance Management → Content tab (URL /legal/compliance/content): what My Compliance shows staff - knowledge-base articles,
 * Do & Don't rules, critical-rule cards and training sessions. Lists, fields and the add / edit / delete come from CatalogController.
 * Article HTML is sanitised before it is stored.
 */
class ContentController extends CatalogController
{
    protected function tab(): string
    {
        return 'content';
    }

    protected function keys(): array
    {
        return array_values(array_diff(ComplianceCatalog::SECTIONS, ComplianceCatalog::SETTINGS));
    }

    public function index(Request $request)
    {
        return $this->show($this->currentKey($request));
    }

    public function completeSession(int $id)
    {
        $session = ComplianceSession::findOrFail($id);
        if ($session->status !== 'completed') {
            $session->status = 'completed';
            $session->save();
        }

        return redirect()->route('compliance.manage.content', ['section' => 'sessions'])->with('success', 'Training session marked as completed.');
    }

    public function destroy(string $section, int $id)
    {
        if ($section === 'articles') {
            $article = ComplianceArticle::findOrFail($id);
            $article->update(['is_active' => false, 'updated_by' => (int) session('user.id')]);

            return redirect()->route('compliance.manage.content', ['section' => 'articles'])->with('success', 'Article archived.');
        }

        return parent::destroy($section, $id);
    }

    protected function prepare(string $section, array &$data, ?int $id): ?string
    {
        if ($section === 'articles') {
            if (trim($data['content'] ?? '') === '') {
                return 'Add article text or supported media.';
            }
            $data['updated_by'] = (int) session('user.id');
        }

        return null;
    }
}
