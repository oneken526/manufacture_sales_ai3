<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

/**
 * Dusk で入力フォームを操作する補助（コンボボックス・日付の欄・画面に無い送信）。
 *
 * 004a の InventoryVerificationData に書いていたものを、003 の Dusk でも使うため 2026-11-22 に切り出した。
 * 見積・受注の入力画面の操作（商品を選んで単価を待つ・試算を待って保存する）は、003 の QuotationOrderTest から
 * 004b の Dusk でも使うため 2026-11-29 に移した。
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
        // 画面を開いた直後は入力欄がまだ描かれていないことがあるため、出るのを待ってから操作する。
        $browser->waitFor($selector)->click($selector)->type($selector, $query)->pause(250)->keys($selector, '{enter}')->pause(300);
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

    /**
     * 明細の行で商品を選び、価格マスタの単価が入るのを待ってから数量を入れる。
     */
    protected function chooseProductWithPrice(Browser $browser, int $index, string $code, string $quantity): void
    {
        $this->chooseInCombobox($browser, "details[{$index}][product_id]", $code);
        $browser->waitUntil("document.querySelector('[name=\"details[{$index}][unit_price]\"]').value !== ''")
            ->type("details[{$index}][quantity]", $quantity);
    }

    /**
     * 金額の試算（POST /document-totals）が終わるのを待ってから保存し、完了の文を待つ。
     *
     * 試算と保存が同時に走ると、2つのリクエストが同じセッションを書き合い、登録はできても完了の文が消えることがある
     * （004a の入庫のロットの照会と同じ。アプリはそのままにする：2026-11-22 ユーザー判断）。入力の最後の変更から
     * 試算が始まるまで 0.3 秒あるため、少し待ってから「計算中」でなくなるのを待つ。
     */
    protected function saveDocument(Browser $browser, string $message): void
    {
        $browser->pause(500)
            ->waitUntil("Alpine.\$data(document.querySelector('form[x-data^=\"documentForm\"]')).totalsStatus !== 'loading'")
            ->press('保存する')->waitForText($message);
    }
}
