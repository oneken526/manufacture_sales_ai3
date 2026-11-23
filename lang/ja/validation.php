<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Laravel標準の英語版（vendor/laravel/framework/.../lang/en/validation.php）を
    | 全キー日本語化したもの。新しいルールを初めて使う際は、このファイルに
    | 対応するメッセージを追加すること（.claude/coding-standards.md 参照）。
    |
    */

    'accepted' => ':attributeを承認してください。',
    'accepted_if' => ':otherが:valueの場合、:attributeを承認してください。',
    'active_url' => ':attributeは有効なURLではありません。',
    'after' => ':attributeには:dateより後の日付を指定してください。',
    'after_or_equal' => ':attributeには:date以降の日付を指定してください。',
    'alpha' => ':attributeはアルファベットのみ使用できます。',
    'alpha_dash' => ':attributeはアルファベット、数字、ダッシュ、アンダースコアのみ使用できます。',
    'alpha_num' => ':attributeはアルファベットと数字のみ使用できます。',
    'any_of' => ':attributeは無効です。',
    'array' => ':attributeには配列を指定してください。',
    'array_keys' => ':attributeには次のキーのみ指定できます: :values。',
    'ascii' => ':attributeには半角の英数字と記号のみ使用できます。',
    'base64' => ':attributeは有効なBase64文字列ではありません。',
    'before' => ':attributeには:dateより前の日付を指定してください。',
    'before_or_equal' => ':attributeには:date以前の日付を指定してください。',
    'between' => [
        'array' => ':attributeの項目数は:min個から:max個の間にしてください。',
        'file' => ':attributeのサイズは:minKBから:maxKBの間にしてください。',
        'numeric' => ':attributeは:minから:maxの間で指定してください。',
        'string' => ':attributeは:min文字から:max文字の間で入力してください。',
    ],
    'boolean' => ':attributeはtrueかfalseで指定してください。',
    'can' => ':attributeに許可されていない値が含まれています。',
    'confirmed' => ':attributeの確認が一致しません。',
    'contains' => ':attributeに必須の値が含まれていません。',
    'current_password' => 'パスワードが正しくありません。',
    'date' => ':attributeには有効な日付を指定してください。',
    'date_equals' => ':attributeには:dateと同じ日付を指定してください。',
    'date_format' => ':attributeは:format形式で指定してください。',
    'decimal' => ':attributeは小数点以下:decimal桁で指定してください。',
    'declined' => ':attributeを否認してください。',
    'declined_if' => ':otherが:valueの場合、:attributeを否認してください。',
    'different' => ':attributeと:otherには異なる値を指定してください。',
    'digits' => ':attributeは:digits桁で指定してください。',
    'digits_between' => ':attributeは:min桁から:max桁の間で指定してください。',
    'dimensions' => ':attributeの画像サイズが正しくありません。',
    'distinct' => ':attributeに重複した値があります。',
    'doesnt_contain' => ':attributeには次のいずれも含めないでください: :values。',
    'doesnt_end_with' => ':attributeは次のいずれかで終わらないようにしてください: :values。',
    'doesnt_start_with' => ':attributeは次のいずれかで始まらないようにしてください: :values。',
    'email' => ':attributeには有効なメールアドレスを指定してください。',
    'encoding' => ':attributeは:encodingでエンコードしてください。',
    'ends_with' => ':attributeは次のいずれかで終わる必要があります: :values。',
    'enum' => '選択された:attributeは無効です。',
    'exists' => '選択された:attributeは無効です。',
    'extensions' => ':attributeには次のいずれかの拡張子を指定してください: :values。',
    'file' => ':attributeにはファイルを指定してください。',
    'filled' => ':attributeに値を入力してください。',
    'gt' => [
        'array' => ':attributeの項目数は:value個より多くしてください。',
        'file' => ':attributeのサイズは:valueKBより大きくしてください。',
        'numeric' => ':attributeは:valueより大きい値を指定してください。',
        'string' => ':attributeは:value文字より多く入力してください。',
    ],
    'gte' => [
        'array' => ':attributeの項目数は:value個以上にしてください。',
        'file' => ':attributeのサイズは:valueKB以上にしてください。',
        'numeric' => ':attributeは:value以上の値を指定してください。',
        'string' => ':attributeは:value文字以上で入力してください。',
    ],
    'hex_color' => ':attributeには有効な16進数カラーコードを指定してください。',
    'image' => ':attributeには画像ファイルを指定してください。',
    'in' => '選択された:attributeは無効です。',
    'in_array' => ':attributeは:otherに存在しません。',
    'in_array_keys' => ':attributeには次のキーのうち少なくとも1つを含めてください: :values。',
    'integer' => ':attributeには整数を指定してください。',
    'ip' => ':attributeには有効なIPアドレスを指定してください。',
    'ipv4' => ':attributeには有効なIPv4アドレスを指定してください。',
    'ipv6' => ':attributeには有効なIPv6アドレスを指定してください。',
    'json' => ':attributeには有効なJSON文字列を指定してください。',
    'list' => ':attributeにはリスト形式の配列を指定してください。',
    'lowercase' => ':attributeは小文字で指定してください。',
    'lt' => [
        'array' => ':attributeの項目数は:value個より少なくしてください。',
        'file' => ':attributeのサイズは:valueKBより小さくしてください。',
        'numeric' => ':attributeは:valueより小さい値を指定してください。',
        'string' => ':attributeは:value文字より少なく入力してください。',
    ],
    'lte' => [
        'array' => ':attributeの項目数は:value個以下にしてください。',
        'file' => ':attributeのサイズは:valueKB以下にしてください。',
        'numeric' => ':attributeは:value以下の値を指定してください。',
        'string' => ':attributeは:value文字以下で入力してください。',
    ],
    'mac_address' => ':attributeには有効なMACアドレスを指定してください。',
    'max' => [
        'array' => ':attributeの項目数は:max個以下にしてください。',
        'file' => ':attributeのサイズは:maxKB以下にしてください。',
        'numeric' => ':attributeは:max以下の値を指定してください。',
        'string' => ':attributeは:max文字以下で入力してください。',
    ],
    'max_digits' => ':attributeは:max桁以下で指定してください。',
    'mimes' => ':attributeには次のいずれかの形式のファイルを指定してください: :values。',
    'mimetypes' => ':attributeには次のいずれかの形式のファイルを指定してください: :values。',
    'min' => [
        'array' => ':attributeの項目数は:min個以上にしてください。',
        'file' => ':attributeのサイズは:minKB以上にしてください。',
        'numeric' => ':attributeは:min以上の値を指定してください。',
        'string' => ':attributeは:min文字以上で入力してください。',
    ],
    'min_digits' => ':attributeは:min桁以上で指定してください。',
    'missing' => ':attributeを指定しないでください。',
    'missing_if' => ':otherが:valueの場合、:attributeを指定しないでください。',
    'missing_unless' => ':otherが:valueでない限り、:attributeを指定しないでください。',
    'missing_with' => ':valuesが指定されている場合、:attributeを指定しないでください。',
    'missing_with_all' => ':valuesがすべて指定されている場合、:attributeを指定しないでください。',
    'multiple_of' => ':attributeは:valueの倍数を指定してください。',
    'not_in' => '選択された:attributeは無効です。',
    'not_regex' => ':attributeの形式が無効です。',
    'numeric' => ':attributeには数値を指定してください。',
    'password' => [
        'letters' => ':attributeには少なくとも1つのアルファベットを含めてください。',
        'mixed' => ':attributeには少なくとも1つの大文字と小文字を含めてください。',
        'numbers' => ':attributeには少なくとも1つの数字を含めてください。',
        'symbols' => ':attributeには少なくとも1つの記号を含めてください。',
        'uncompromised' => '指定された:attributeは漏えいしたデータの中に見つかりました。別の:attributeを指定してください。',
    ],
    'present' => ':attributeを指定してください。',
    'present_if' => ':otherが:valueの場合、:attributeを指定してください。',
    'present_unless' => ':otherが:valueでない限り、:attributeを指定してください。',
    'present_with' => ':valuesが指定されている場合、:attributeを指定してください。',
    'present_with_all' => ':valuesがすべて指定されている場合、:attributeを指定してください。',
    'prohibited' => ':attributeは指定できません。',
    'prohibited_if' => ':otherが:valueの場合、:attributeは指定できません。',
    'prohibited_if_accepted' => ':otherが承認された場合、:attributeは指定できません。',
    'prohibited_if_declined' => ':otherが否認された場合、:attributeは指定できません。',
    'prohibited_unless' => ':otherが:valuesのいずれかでない限り、:attributeは指定できません。',
    'prohibits' => ':attributeが指定されている場合、:otherは指定できません。',
    'regex' => ':attributeの形式が無効です。',
    'required' => ':attributeは必須項目です。',
    'required_array_keys' => ':attributeには次のキーを含めてください: :values。',
    'required_if' => ':otherが:valueの場合、:attributeは必須項目です。',
    'required_if_accepted' => ':otherが承認された場合、:attributeは必須項目です。',
    'required_if_declined' => ':otherが否認された場合、:attributeは必須項目です。',
    'required_unless' => ':otherが:valuesのいずれかでない限り、:attributeは必須項目です。',
    'required_with' => ':valuesが指定されている場合、:attributeは必須項目です。',
    'required_with_all' => ':valuesがすべて指定されている場合、:attributeは必須項目です。',
    'required_without' => ':valuesが指定されていない場合、:attributeは必須項目です。',
    'required_without_all' => ':valuesがいずれも指定されていない場合、:attributeは必須項目です。',
    'same' => ':attributeと:otherは一致させてください。',
    'size' => [
        'array' => ':attributeの項目数は:size個にしてください。',
        'file' => ':attributeのサイズは:sizeKBにしてください。',
        'numeric' => ':attributeは:sizeを指定してください。',
        'string' => ':attributeは:size文字で入力してください。',
    ],
    'starts_with' => ':attributeは次のいずれかで始まる必要があります: :values。',
    'string' => ':attributeには文字列を指定してください。',
    'timezone' => ':attributeには有効なタイムゾーンを指定してください。',
    'unique' => ':attributeは既に使用されています。',
    'uploaded' => ':attributeのアップロードに失敗しました。',
    'uppercase' => ':attributeは大文字で指定してください。',
    'url' => ':attributeには有効なURLを指定してください。',
    'ulid' => ':attributeには有効なULIDを指定してください。',
    'uuid' => ':attributeには有効なUUIDを指定してください。',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | "attribute.rule" の形式で、特定の項目×ルールの組み合わせに対する
    | 個別メッセージをここに追加できる。
    |
    */

    'custom' => [
        // 小数の桁のエラー文。既定の文は分かりにくいため、明細の数量・単価（ValidatesDocumentDetails）と同じ書き方に差し替える。
        'standard_price' => ['decimal' => '標準単価は小数2桁までで入力してください。'],
        'cost_price' => ['decimal' => '仕入単価は小数2桁までで入力してください。'],
        'credit_limit' => ['decimal' => '与信限度額は小数2桁までで入力してください。'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | :attributeプレースホルダを日本語の項目名に置き換える。
    | 新しいフィールドを追加した際は、ここに表示名を追加すること。
    |
    */

    // リソースによって意味が変わる項目（nameなど）は、各FormRequestのattributes()で上書きする。
    'attributes' => [
        'name' => '氏名',
        'email' => 'メールアドレス',
        'password' => 'パスワード',
        'password_confirmation' => 'パスワード（確認）',
        'description' => '説明',
        'is_retired' => '退職フラグ',
        'is_staff' => '担当者としての計上',
        'role_ids' => '割り当てロール',
        'role_ids.*' => '割り当てロール',
        'token' => 'トークン',
        // 002 マスタ管理。コード・名称はリソースによって意味が変わるため、
        // 各FormRequestのattributes()で「会社コード」「拠点名」等に上書きする。
        'code' => 'コード',
        'is_inactive' => '無効フラグ',
        'is_group_company' => 'グループ会社',
        'office_id' => '所属拠点',
        'address' => '住所',
        'credit_limit' => '与信限度額',
        'closing_day' => '締め日',
        'payment_terms' => '支払条件',
        'rounding_method' => '端数処理方式',
        'is_default' => '既定納品先フラグ',
        'spec' => '規格',
        'unit' => '単位',
        'standard_price' => '標準単価',
        'cost_price' => '仕入単価',
        'tax_category' => '税区分',
        'category' => '商品カテゴリ',
        'customer_id' => '得意先',
        'product_id' => '商品',
        'warehouse_id' => '倉庫',
        'unit_price' => '単価',
        'valid_from' => '適用開始日',
        'valid_to' => '適用終了日',
    ],

];
