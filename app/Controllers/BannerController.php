<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Banner;

final class BannerController
{
    public function click(Request $request): void
    {
        $banner = Banner::find((int) $request->param('id'));
        $url = (string) ($banner['target_url'] ?? '');
        if ($banner === null || !Banner::isLive($banner) || !Banner::urlAllowed($url)) {
            Response::redirect('/');
        }
        Banner::track((int) $banner['id'], 'click');
        Response::redirect($url);
    }
}
