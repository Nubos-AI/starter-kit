<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Support\Views\DocumentHeads;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\View\Component;

class DocumentHead extends Component
{
    public ?Htmlable $head;

    /**
     * @param  array<string, mixed>  $page
     */
    public function __construct(DocumentHeads $heads, Request $request, array $page = [])
    {
        $this->head = $heads->headFor($request, $page);
    }

    public function render(): string
    {
        return <<<'blade'
@if($head)
{!! $head->toHtml() !!}
@else
<x-default-document-head />
@endif
blade;
    }
}
