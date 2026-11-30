<?php

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Controller;
use App\Models\Legal\VendorOnboarding\VendorAnswer;
use App\Models\Legal\VendorOnboarding\VendorDocument;
use App\Models\Legal\VendorOnboarding\VendorDocumentField;
use App\Models\Legal\VendorOnboarding\VendorQuestion;
use App\Models\Legal\VendorOnboarding\VendorQuestionCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class VendorCatalogController extends Controller
{
    public function storeCategory(Request $request)
    {
        VendorQuestionCategory::create($this->category($request));
        return back()->with('success', 'Question category added.');
    }

    public function updateCategory(Request $request, VendorQuestionCategory $category)
    {
        $category->update($this->category($request) + ['is_active' => $request->boolean('is_active')]);
        return back()->with('success', 'Question category updated.');
    }

    public function destroyCategory(VendorQuestionCategory $category)
    {
        return $this->remove($category, $category->questions()->exists(), 'Question category');
    }

    public function destroyQuestion(VendorQuestion $question)
    {
        return $this->remove($question, VendorAnswer::where('question_id', $question->id)->exists(), 'Question');
    }

    public function destroyField(VendorDocumentField $field)
    {
        return $this->remove($field, VendorDocument::where('field_id', $field->id)->exists(), 'Document type');
    }

    private function remove(Model $item, bool $referenced, string $label)
    {
        if ($referenced || $item->legacy_id) {
            $item->update(['is_active' => false]);
            return back()->with('success', $label . ' switched off. Existing references are preserved.');
        }

        $item->delete();
        return back()->with('success', $label . ' deleted.');
    }

    private function category(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
    }
}
