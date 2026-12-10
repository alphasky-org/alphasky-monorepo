<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Enums\BaseStatusEnum;
use Alphasky\Base\Facades\BaseHelper;
use Alphasky\Page\Forms\PageForm;
use Alphasky\Page\Http\Requests\PageRequest;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DraftPage
{
    public function create(array $plan, User $actor): array
    {
        $request = PageRequest::create(route('pages.store'), 'POST', [
            'name'=>trim($plan['title']), 'content'=>nl2br(e($plan['content'] ?? ''), false), 'status'=>BaseStatusEnum::DRAFT,
            'user_id'=>$actor->getKey(), 'is_slug_editable'=>1,
        ]);
        $request->setUserResolver(fn () => $actor);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return DB::transaction(function () use ($request, $actor) {
            $form = PageForm::create()->setRequest($request)->save();
            $page = $form->getModel()->refresh();
            if ($page->getRawOriginal('status') !== BaseStatusEnum::DRAFT
                || (string) $page->getRawOriginal('user_id') !== (string) $actor->getKey()
                || $page->getRawOriginal('name') !== BaseHelper::clean($request->input('name'))
                || (string) $page->getRawOriginal('content') !== $request->input('content')) {
                throw new RuntimeException('draft_page_verification_failed');
            }

            return ['page_id'=>$page->getKey(), 'edit_url'=>route('pages.edit', $page->getKey(), false)];
        });
    }
}
