<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

/**
 * Dusk で入力フォームを操作する補助（コンボボックス・日付の欄・画面に無い送信）。
 *
 * 004a の InventoryVerificationData に書いていたものを、003 の Dusk でも使うため 2026-11-22 に切り出した。
 */
trait OperatesFormControls
{
    /**
     * コンボボックスで選ぶ（コード・名称の一部を入力して、絞り込んだ候補の先頭を Enter で選ぶ）。
     * $name は送信名（customer_id・details[0][product_id] など）。コンボボックスは送信用の hidden の直後に入力欄を置く。
     */
    protected function chooseInCombobox(Browser $browser, string $name, string $query): void
    {
        $selector = "input[name='{$name}'] + input";
        $browser->click($selector)->type($selector, $query)->pause(250)->keys($selector, '{enter}')->pause(300);
    }

    /**
     * 日付の欄に値を入れる（Chrome の日付の欄は入力の形が地域で変わるため、値を直接入れて input・change を送る）。
     */
    protected function setDate(Browser $browser, string $selector, string $value): void
    {
        $browser->script(sprintf(
            "const el = document.querySelector(%s); el.value = %s; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true }));",
            json_encode($selector),
            json_encode($value)
        ));
    }

    /**
     * 画面のボタンを使わず、フォームを直接送信する（ボタンが出ないときに、サーバーが拒否することを確かめる）。
     *
     * @param  array<string, string>  $fields
     */
    protected function submitDirectly(Browser $browser, string $url, string $method, array $fields = []): void
    {
        $browser->script(sprintf(
            "const f = document.createElement('form'); f.method = 'POST'; f.action = %s;
             const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
             add('_token', document.querySelector('input[name=_token]').value); add('_method', %s);
             Object.entries(%s).forEach(([n, v]) => add(n, v));
             document.body.appendChild(f); f.submit();",
            json_encode($url),
            json_encode($method),
            json_encode((object) $fields)
        ));
        $browser->pause(800);
    }
}
