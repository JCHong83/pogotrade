<?php

use App\Support\Slug;

it('romanizes Korean and transliterates Latin scripts', function (string $text, string $slug) {
    expect(Slug::make($text, 'company'))->toBe($slug);
})->with([
    ['삼성전자', 'samseongjeonja'],
    ['한국어', 'hangugeo'],
    ['서울 무역', 'seoul-muyeok'],
    ['달러', 'dalleo'],
    ['(주)한빛 Tech', 'hanbit-tech'],
    ['주식회사 한빛', 'hanbit'],
    ['Łódź Spółka', 'lodz-spolka'],
    ['Müller GmbH', 'muller-gmbh'],
    ['???', 'company'],
]);
