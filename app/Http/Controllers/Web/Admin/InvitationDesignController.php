<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\InvitationDesign;
use App\Models\InvitationDesignField;
use App\Support\InvitationPreview;
use App\Support\PublicUpload;
use App\Support\TicketDesigns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvitationDesignController extends Controller
{
    public function index(Request $request): View
    {
        $query = InvitationDesign::query()->ordered()->with('category')->withCount(['fields', 'events']);

        if ($search = $request->string('q')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->string('status')->toString() === 'active');
        }

        if ($request->filled('audience')) {
            $query->where('audience', $request->string('audience')->toString());
        }

        if ($request->filled('category')) {
            $query->where('private_event_category_id', $request->integer('category'));
        }

        $designs = $query->paginate(20)->withQueryString();
        $categories = $this->privateCategoryOptions(false);

        return view('admin.invitation-designs.index', compact('designs', 'categories'));
    }

    public function create(): View
    {
        return view('admin.invitation-designs.form', [
            'design' => new InvitationDesign([
                'audience' => InvitationDesign::AUDIENCE_PRIVATE,
                'tier' => 'standard',
                'render_mode' => 'blade',
                'blade_key' => 'blush_petal',
                'is_active' => true,
                'is_default' => false,
                'accent' => '#705898',
                'card_bg' => '#faf7fc',
                'text_color' => '#3d3348',
                'muted_color' => '#6b6280',
                'border_color' => '#c5a059',
            ]),
            'categories' => $this->privateCategoryOptions(true),
            'bladeTemplates' => TicketDesigns::bladeTemplateOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $audience = $data['audience'] ?? InvitationDesign::AUDIENCE_PRIVATE;

        if ($audience === InvitationDesign::AUDIENCE_PUBLIC) {
            $data['name'] = $data['name'] ?: 'Ekaadh Classic';
            $data['private_event_category_id'] = null;
            $data['blade_key'] = 'public';
            $data['tier'] = 'standard';
            $data['ticket_price'] = null;
            $data['premium_surcharge'] = null;
        } else {
            $data['name'] = $this->autoName((int) $data['private_event_category_id']);
            $data['is_default'] = false;
        }

        $data['description'] = null;
        $data['graphic_path'] = $this->storeGraphic($request->file('graphic'));
        $data['thumbnail_path'] = $this->storeGraphic($request->file('thumbnail'), 'thumbs') ?: $data['graphic_path'];
        $data['is_active'] = $request->boolean('is_active', true);
        $data['is_default'] = $audience === InvitationDesign::AUDIENCE_PUBLIC
            ? $request->boolean('is_default', true)
            : false;
        $data['sort_order'] = $data['sort_order'] ?? ((int) InvitationDesign::query()->max('sort_order') + 1);

        $design = InvitationDesign::query()->create($data);
        $design->syncDefaultBuyerFields();

        return redirect()
            ->route('admin.invitation-designs.edit', $design)
            ->with('success', 'Design created.');
    }

    public function edit(InvitationDesign $invitationDesign): View
    {
        return view('admin.invitation-designs.form', [
            'design' => $invitationDesign,
            'categories' => $this->privateCategoryOptions(false),
            'bladeTemplates' => TicketDesigns::bladeTemplateOptions(),
        ]);
    }

    private function velvetPath(InvitationDesign $design): string
    {
        abort_unless($design->isPrivateAudience() && $design->blade_key === 'velvet_gold'
            && $design->render_mode === 'blade', 404);

        return 'invitation-drafts/velvet-v1/'.$design->getKey().'.json';
    }

    public function velvet(InvitationDesign $invitationDesign): View
    {
        $path = $this->velvetPath($invitationDesign);
        $disk = Storage::disk('local');
        $draft = $disk->exists($path) ? $disk->json($path) : null;

        return view('admin.invitation-designs.velvet', ['design' => $invitationDesign, 'draft' => $draft]);
    }

    public function saveVelvet(Request $request, InvitationDesign $invitationDesign): JsonResponse
    {
        $path = $this->velvetPath($invitationDesign);
        // Store only the two layout definitions. No customer input or photo bytes.
        $data = $request->validate([
            'layouts' => ['required', 'array:photo,plain', 'required_array_keys:photo,plain'],
            'layouts.*' => ['required', 'array:background,accent,ink,size,style,spacing,heading,branch,frame,width,qr_position'],
            'layouts.*.qr_position' => ['sometimes', Rule::in(['above', 'below'])],
            'layouts.*.background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'layouts.*.accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'layouts.*.ink' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'layouts.*.size' => ['required', 'integer', 'between:30,76'],
            'layouts.*.style' => ['required', Rule::in(['italic', 'normal'])],
            'layouts.*.spacing' => ['required', 'integer', 'between:0,14'],
            'layouts.*.heading' => ['required', 'string', 'max:42'],
            'layouts.*.branch' => ['required', 'boolean'],
            'layouts.*.frame' => ['required', Rule::in(['arch', 'round', 'square'])],
            'layouts.*.width' => ['required', 'integer', 'between:28,47'],
        ]);
        abort_unless(Storage::disk('local')->put($path, json_encode($data['layouts'], JSON_THROW_ON_ERROR)), 500);
        if ($request->boolean('use_for_checkout')) {
            abort_unless(Storage::disk('local')->put(
                \App\Support\VelvetGold::path($invitationDesign),
                json_encode($data['layouts'], JSON_THROW_ON_ERROR)
            ), 500);
        }

        return response()->json(['saved' => true]);
    }

    public function update(Request $request, InvitationDesign $invitationDesign): RedirectResponse
    {
        $data = $this->validated($request, $invitationDesign);
        $audience = $data['audience'] ?? $invitationDesign->audience;

        if ($audience === InvitationDesign::AUDIENCE_PUBLIC) {
            if ($request->filled('name')) {
                $data['name'] = $request->string('name')->trim()->toString();
            }
            $data['private_event_category_id'] = null;
            $data['blade_key'] = 'public';
            $data['tier'] = 'standard';
            $data['ticket_price'] = null;
            $data['premium_surcharge'] = null;
            $data['is_default'] = $request->boolean('is_default');
        } else {
            unset($data['name'], $data['description']);
            $data['is_default'] = false;
        }

        if ($file = $request->file('graphic')) {
            $data['graphic_path'] = $this->storeGraphic($file);
            if (! $request->file('thumbnail')) {
                $data['thumbnail_path'] = $data['graphic_path'];
            }
        }
        if ($file = $request->file('thumbnail')) {
            $data['thumbnail_path'] = $this->storeGraphic($file, 'thumbs');
        }
        $data['is_active'] = $request->boolean('is_active');

        $invitationDesign->update($data);
        $invitationDesign->syncDefaultBuyerFields();

        return back()->with('success', 'Design updated.');
    }

    public function preview(InvitationDesign $invitationDesign): View
    {
        $invitationDesign->load('fields');
        $preview = InvitationPreview::make($invitationDesign);

        return view('invitations.preview-frame', $preview + [
            'showQr' => $invitationDesign->isPublicAudience(),
            'withEnvelope' => true,
            'autoOpen' => false,
        ]);
    }

    public function destroy(InvitationDesign $invitationDesign): RedirectResponse
    {
        $invitationDesign->events()->update(['invitation_design_id' => null]);
        $invitationDesign->fields()->delete();
        $invitationDesign->delete();

        return redirect()
            ->route('admin.invitation-designs.index')
            ->with('success', 'Design deleted.');
    }

    public function toggle(InvitationDesign $invitationDesign): RedirectResponse
    {
        $invitationDesign->update(['is_active' => ! $invitationDesign->is_active]);

        return back()->with('success', $invitationDesign->is_active ? 'Design activated.' : 'Design deactivated.');
    }

    public function storeField(Request $request, InvitationDesign $invitationDesign): RedirectResponse
    {
        abort_if($invitationDesign->isPublicAudience(), 404);

        $data = $this->validatedField($request, $invitationDesign);
        $data['invitation_design_id'] = $invitationDesign->id;
        $data['sort_order'] = $data['sort_order'] ?? ((int) $invitationDesign->fields()->max('sort_order') + 1);
        $data['is_required'] = $request->boolean('is_required');
        $data['maps_to_couple'] = $request->boolean('maps_to_couple');
        $data['show_on_card'] = $request->boolean('show_on_card', true);

        InvitationDesignField::query()->create($data);

        return back()->with('success', 'Field added.');
    }

    public function updateField(Request $request, InvitationDesign $invitationDesign, InvitationDesignField $field): RedirectResponse|JsonResponse
    {
        abort_unless($field->invitation_design_id === $invitationDesign->id, 404);
        abort_if($invitationDesign->isPublicAudience(), 404);

        $data = $this->validatedField($request, $invitationDesign, $field);
        $data['is_required'] = $request->boolean('is_required');
        $data['maps_to_couple'] = $request->boolean('maps_to_couple');
        $data['show_on_card'] = $request->boolean('show_on_card');

        $field->update($data);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'field' => $field->fresh()->toCatalogArray(),
            ]);
        }

        return back()->with('success', 'Field updated.');
    }

    public function destroyField(InvitationDesign $invitationDesign, InvitationDesignField $field): RedirectResponse
    {
        abort_unless($field->invitation_design_id === $invitationDesign->id, 404);
        $field->delete();

        return back()->with('success', 'Field removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?InvitationDesign $design = null): array
    {
        $audience = $request->input('audience', $design?->audience ?? InvitationDesign::AUDIENCE_PRIVATE);
        $isPublic = $audience === InvitationDesign::AUDIENCE_PUBLIC;

        return $request->validate([
            'audience' => ['required', Rule::in([InvitationDesign::AUDIENCE_PRIVATE, InvitationDesign::AUDIENCE_PUBLIC])],
            'name' => [$isPublic ? 'nullable' : 'nullable', 'string', 'max:120'],
            'private_event_category_id' => [
                $isPublic ? 'nullable' : 'required',
                'integer',
                Rule::exists('categories', 'id')->where(
                    fn ($q) => $q->where('parent_id', Category::privateRoot()?->id ?? 0)
                ),
            ],
            'tier' => [$isPublic ? 'nullable' : 'required', Rule::in(['standard', 'premium'])],
            'ticket_price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'premium_surcharge' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'render_mode' => ['required', Rule::in(['blade', 'overlay'])],
            'blade_key' => ['nullable', 'string', 'max:80'],
            'is_default' => ['nullable', 'boolean'],
            'accent' => ['nullable', 'string', 'max:20'],
            'accent_soft' => ['nullable', 'string', 'max:20'],
            'header_from' => ['nullable', 'string', 'max:20'],
            'header_to' => ['nullable', 'string', 'max:20'],
            'card_bg' => ['nullable', 'string', 'max:20'],
            'text_color' => ['nullable', 'string', 'max:20'],
            'muted_color' => ['nullable', 'string', 'max:20'],
            'border_color' => ['nullable', 'string', 'max:20'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'graphic' => [
                ($design || $request->input('render_mode', 'blade') !== 'overlay') ? 'nullable' : 'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:10240',
            ],
            'thumbnail' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
        ], [
            'graphic.uploaded' => 'The graphic failed to upload. Use a PNG/JPG/WebP under 10MB and try again.',
            'graphic.mimetypes' => 'The graphic must be a PNG, JPG, or WebP image.',
            'graphic.max' => 'The graphic may not be greater than 10MB.',
            'thumbnail.uploaded' => 'The thumbnail failed to upload. Use a PNG/JPG/WebP under 4MB.',
            'thumbnail.mimetypes' => 'The thumbnail must be a PNG, JPG, or WebP image.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedField(Request $request, InvitationDesign $design, ?InvitationDesignField $field = null): array
    {
        $rawKey = (string) $request->input('field_key', '');
        $normalizedKey = strtolower(trim($rawKey));
        $normalizedKey = preg_replace('/[^a-z0-9]+/', '_', $normalizedKey) ?? '';
        $normalizedKey = trim($normalizedKey, '_');
        if ($normalizedKey === '' && $request->filled('label')) {
            $fromLabel = strtolower(trim((string) $request->input('label')));
            $fromLabel = preg_replace('/[^a-z0-9]+/', '_', $fromLabel) ?? '';
            $normalizedKey = trim($fromLabel, '_');
        }
        $request->merge(['field_key' => $normalizedKey]);

        return $request->validate([
            'field_key' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('invitation_design_fields', 'field_key')
                    ->where(fn ($q) => $q->where('invitation_design_id', $design->id))
                    ->ignore($field?->id),
            ],
            'label' => ['required', 'string', 'max:120'],
            'field_type' => ['required', Rule::in([
                'text',
                'textarea',
                'qr',
                ...\App\Support\InvitationDateFields::TYPES,
            ])],
            'placeholder' => ['nullable', 'string', 'max:180'],
            'default_text' => ['nullable', 'string', 'max:255'],
            'pos_x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pos_y' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'box_width' => ['nullable', 'numeric', 'min:5', 'max:100'],
            'font_size' => ['nullable', 'integer', 'min:8', 'max:72'],
            'font_family' => ['nullable', 'string', 'max:80'],
            'font_weight' => ['nullable', 'string', 'max:30'],
            'font_style' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', 'string', 'max:20'],
            'text_align' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Category>
     */
    private function privateCategoryOptions(bool $activeOnly = false)
    {
        $privateId = Category::privateRoot()?->id;
        if (! $privateId) {
            return collect();
        }

        $q = Category::query()->childrenOf($privateId)->ordered();
        if ($activeOnly) {
            $q->active();
        }

        return $q->get(['id', 'name']);
    }

    private function autoName(int $categoryId): string
    {
        $category = Category::query()->find($categoryId);
        $base = $category?->name ?: 'Design';
        $n = (int) InvitationDesign::query()->where('private_event_category_id', $categoryId)->count() + 1;

        return $base.' '.$n;
    }

    private function storeGraphic(?UploadedFile $file, string $subdir = ''): ?string
    {
        if (! $file) {
            return null;
        }

        if (! $file->isValid()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'graphic' => ['The graphic failed to upload ('.$file->getErrorMessage().'). Try a smaller PNG/JPG under 10MB.'],
            ]);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'png');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = match ($file->getMimeType()) {
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
                default => 'png',
            };
        }

        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'design';
        $name = $base.'-'.Str::random(6).'.'.$ext;
        $directory = 'images/invitations'.($subdir ? '/'.$subdir : '');

        try {
            return PublicUpload::store($file, $directory, $name);
        } catch (\Throwable $e) {
            report($e);

            throw \Illuminate\Validation\ValidationException::withMessages([
                'graphic' => ['The image could not be saved on the server. Please try a different file or contact support.'],
            ]);
        }
    }
}
