<?php

namespace App\Http\Controllers\Legal\Compliance;

use App\Http\Controllers\Controller;
use App\Models\Compliance\ComplianceArticle;
use App\Models\Employee;
use App\Support\Compliance\ArticleMedia;
use App\Support\Compliance\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ArticleMediaController extends Controller
{
    public function show(Request $request, string $name)
    {
        $employee = Employee::find($request->session()->get('user.id'));
        $canManage = $request->session()->get('user.type') === 'employee'
            && $employee?->canAccessMenu(config('compliance.slugs.manage'));
        abort_unless($canManage || ComplianceArticle::published()
            ->where('content', 'like', '%src="'.ArticleMedia::url($name).'"%')->exists(), 404);

        $disk = Storage::disk('local');
        $path = ArticleMedia::DIRECTORY.$name;
        abort_unless($disk->exists($path), 404);
        $mime = array_search(pathinfo($name, PATHINFO_EXTENSION), ArticleMedia::EXTENSIONS, true);

        return $disk->response($path, $name, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeEditing($request);
        $request->validate(['image' => 'required|file|image|mimes:jpeg,png,gif,webp|max:8192']);
        $file = $request->file('image');
        $bytes = $file->get();
        $name = ArticleMedia::name($bytes, $file->getMimeType());
        ArticleMedia::put($name, $bytes);

        return response()->json(['url' => ArticleMedia::url($name)]);
    }

    public function previewHtml(Request $request)
    {
        $this->authorizeEditing($request);
        $data = $request->validate(['content' => 'nullable|string|max:200000']);

        return response()->json(['html' => HtmlSanitizer::clean($data['content'] ?? '')]);
    }

    public function preview(int $id)
    {
        return response()->view('legal.compliance.my.article', [
            'article' => ComplianceArticle::with('category')->findOrFail($id),
            'related' => collect(),
            'preview' => true,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function authorizeEditing(Request $request): void
    {
        $employee = Employee::find($request->session()->get('user.id'));
        $slug = config('compliance.slugs.manage');
        abort_unless($employee && ($employee->hasMenuPermission($slug, 'can_create')
            || $employee->hasMenuPermission($slug, 'can_edit')), 403);
    }
}
