# BookShelf 書籍レビューアプリ

## 概要

書籍を登録・閲覧し、レビューの投稿やお気に入り登録ができる書籍レビューアプリです。
ジャンルによる分類、レビューへの「いいね」、平均評価に基づくランキングを備え、外部アプリケーション向けの公開API（JSON）も提供します。

COACHTECHの模擬案件として、Traditional Web（Blade + セッション認証）と公開APIの2構成で実装しています（基本機能・応用機能の両方を含みます）。

### 実装した機能

- 認証（会員登録・ログイン・ログアウト）: Laravel Fortify
- 書籍の一覧・詳細・登録・編集・削除（編集・削除は登録者のみ）
- レビューの投稿・編集・削除（編集・削除は投稿者のみ）
- ジャンルの一覧・詳細・登録・編集・削除（書籍が紐付くジャンルは削除不可）
- お気に入りの追加・解除、お気に入り一覧
- レビューへのいいね（追加・取り消し）
- 平均評価ランキング TOP10
- 公開API（書籍の一覧・詳細は認証なし、登録・更新・削除は Sanctum のトークン認証が必要）

#### 応用機能

- 書籍一覧の検索・絞り込み・並び替え（キーワード・ジャンル・並び順。条件はページ送りでも引き継ぎ）
- ISBN検索（ISBN-13から Google Books API で書籍情報を取得し、登録フォームに自動入力）
- マイ読書レポート（総レビュー数・読了冊数・平均評価、評価分布、高評価書籍TOP5、ジャンル別評価傾向TOP5）
- 読書計画（書籍ごとに期日を決めて登録・期日の変更・読了・削除。状態は進行中・完了・期限切れ）
- 通知（期日の3日前・当日・3日後のリマインダーを通知一覧に表示。既読にできる）
- 日次バッチ（毎日20時に、期日を過ぎた進行中の計画を期限切れにして、リマインダー通知を送る）
- 公開APIの書き込み系エンドポイントに Laravel Sanctum のトークン認証を追加（所有者のみ更新・削除可）

## 使用技術

| 種類 | 内容 |
|---|---|
| フレームワーク | Laravel 10.x |
| 言語 | PHP 8.5 |
| データベース | MySQL 8.4 |
| 認証 | Laravel Fortify（Web） / Laravel Sanctum（公開APIのトークン認証） |
| 外部API | Google Books API（Laravel標準のHTTPクライアントで連携） |
| 環境 | Docker / Laravel Sail / phpMyAdmin |
| フロントエンド | Blade / Vite / Tailwind CSS ^3.4.0 / @tailwindcss/forms / Alpine.js |
| コード整形 | Laravel Pint |
| テスト | PHPUnit |

## 開発環境URL

| 内容 | URL |
|---|---|
| アプリケーション | http://localhost |
| phpMyAdmin | http://localhost:8080 |

## 環境構築手順

前提: Docker Desktop と Git がインストールされていること。

### 1. リポジトリを取得する

```bash
git clone https://github.com/kaochin42/bookshelf_app.git
cd bookshelf_app
```

### 2. 環境変数ファイルを用意する

```bash
cp .env.example .env
```

`.env` のデータベース設定が以下と一致していることを確認します。
`DB_HOST` は `localhost` ではなく、Dockerコンテナ名の `mysql` を指定します。

```
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

### 3. PHPの依存パッケージをインストールする

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html -e COMPOSER_CACHE_DIR=/tmp/composer_cache laravelsail/php82-composer:latest composer install --ignore-platform-reqs
```

### 4. Sailを起動する

```bash
./vendor/bin/sail up -d
```

> Apple Silicon（M1/M2/M3）のMacで `no matching manifest for linux/arm64/v8` が出る場合は、`compose.yaml` の `mysql` サービスに `platform: 'linux/amd64'` を追加してください。

以降のコマンドを短く書くため、任意でエイリアスを設定します。

```bash
echo "alias sail='[ -f sail ] && bash sail || bash vendor/bin/sail'" >> ~/.zshrc
exec $SHELL
```

### 5. アプリケーションキーを生成する

```bash
sail artisan key:generate
```

### 6. テーブル作成と初期データの投入

```bash
sail artisan migrate --seed
```

やり直す場合（全テーブルを作り直して初期データを再投入）:

```bash
sail artisan migrate:fresh --seed
```

### 7. フロントエンドをセットアップして起動する

```bash
sail npm install
sail npm run dev
```

`sail npm run dev` は開発中ずっと起動したままにしてください。
このターミナルは開いたままにして、他のコマンドは別のターミナルで実行します。

### 8. ブラウザで確認する

http://localhost を開きます。

### 日本語化について

`config/app.php` の `locale` を `ja` にし、`lang/ja/` にメッセージファイルを手動で配置しています。
`laravel-lang/*` 系のパッケージは導入していません。

## ログイン用テストユーザー

初期データとして5名のユーザーが登録されます（パスワードはすべて `password`）。

| 名前 | メールアドレス |
|---|---|
| 山田太郎 | yamada@example.com |
| 鈴木花子 | suzuki@example.com |
| 田中一郎 | tanaka@example.com |
| 佐藤美咲 | sato@example.com |
| 高橋健太 | takahashi@example.com |

初期データ: ユーザー5件、ジャンル10件、書籍11件（登録者は5名にランダムに割り当て）、レビュー（各書籍2〜4件・評価1〜5・投稿者はランダム）、お気に入り、いいね、読書計画6件。

### 読書計画の初期データ

読書計画は山田太郎に5件、鈴木花子に1件が登録されます。期日は**シーダーを実行した日**が基準です。

| No | ユーザー | 期日 | 状態 | 確認できること |
|---|---|---|---|---|
| 1 | 山田太郎 | 実行日の3日後 | 進行中 | 3日前リマインダーの対象 |
| 2 | 山田太郎 | 実行日 | 進行中 | 当日リマインダーの対象 |
| 3 | 山田太郎 | 実行日の3日前 | 進行中 | バッチで期限切れになり、3日後リマインダーの対象にもなる |
| 4 | 山田太郎 | 実行日の7日後 | 進行中 | リマインダーの対象外 |
| 5 | 山田太郎 | 実行日の10日前 | 完了（完了日は実行日の5日前） | 完了済み |
| 6 | 鈴木花子 | 実行日の5日後 | 進行中 | 山田太郎でログイン中に `/reading-plans/6/edit` を開くと 403 になる |

日をまたぐと「3日前」などの対象がずれるため、動作確認の直前に `sail artisan migrate:fresh --seed` で入れ直してください。

## 画面一覧

| 画面 | パス | 認証 |
|---|---|---|
| 書籍一覧（トップ） | `GET /` または `GET /books` | 不要 |
| 書籍詳細 | `GET /books/{book}` | 不要 |
| 書籍登録 | `GET /books/create` | 必要 |
| 書籍編集 | `GET /books/{book}/edit` | 必要（登録者のみ） |
| ジャンル一覧・詳細・登録・編集 | `/genres` 配下 | 必要 |
| レビュー編集 | `GET /reviews/{review}/edit` | 必要（投稿者のみ） |
| お気に入り一覧 | `GET /favorites` | 必要 |
| ランキング | `GET /ranking` | 不要 |
| ログイン | `GET /login` | - |
| 会員登録 | `GET /register` | - |
| 書籍一覧の検索・絞り込み・並び替え | `GET /books?keyword=…&genre=…&sort=…`（sort は newest / oldest / rating / title） | 不要 |
| 書籍登録・編集のISBN検索 | `GET /books/isbn/{isbn}`（JSONを返す。登録・編集画面から呼び出し） | 必要 |
| マイ読書レポート | `GET /reports` | 必要 |
| 読書計画一覧（状態で絞り込み） | `GET /reading-plans?status=…` | 必要 |
| 読書計画作成 | `GET /reading-plans/create` | 必要 |
| 読書計画編集 | `GET /reading-plans/{reading_plan}/edit` | 必要（所有者のみ・完了済みは403） |
| 読書計画の読了・削除 | `POST /reading-plans/{reading_plan}/complete` / `DELETE /reading-plans/{reading_plan}` | 必要（所有者のみ） |
| 通知一覧 | `GET /notifications` | 必要 |
| 通知の既読化 | `POST /notifications/{id}/read` | 必要（自分の通知のみ） |

## APIエンドポイント一覧

ベースURL: `http://localhost/api/v1`

読み取り（GET）は認証なしで利用できます。書き込み系（POST / PUT / DELETE）は Laravel Sanctum のトークン認証が必要です。

| メソッド | パス | 概要 | 認証 | 成功時 |
|---|---|---|---|---|
| GET | `/api/v1/books` | 書籍一覧を取得（keyword・genre_id・page・per_page で検索・絞り込み。1ページ20件） | 不要 | 200 |
| GET | `/api/v1/books/{book}` | 書籍詳細を取得（ジャンル・レビューを含む） | 不要 | 200 |
| POST | `/api/v1/books` | 書籍を登録（登録者はトークンのユーザー。`user_id` は送っても無視） | 必要 | 201 |
| PUT | `/api/v1/books/{book}` | 書籍を更新（所有者のみ） | 必要 | 200 |
| DELETE | `/api/v1/books/{book}` | 書籍を削除（所有者のみ。関連データも削除） | 必要 | 204 |

- 存在しないIDは `404`（`{"error": "書籍が見つかりませんでした。"}`）
- バリデーションエラーは `422`（日本語メッセージ）
- トークンなしで書き込み系を呼ぶと `401`（Laravel標準の `{"message": "Unauthenticated."}`）
- 他人の書籍の更新・削除は `403`（`{"error": "この操作を実行する権限がありません。"}`）

### APIトークンの発行と使い方

動作確認用のトークンは、ログイン用のAPIではなく、tinker で発行します（山田太郎の例）。

```bash
sail artisan tinker --execute="echo User::where('email', 'yamada@example.com')->first()->createToken('動作確認用')->plainTextToken;"
```

表示された文字列を、`Authorization: Bearer <トークン>` ヘッダーに付けてリクエストします。

```bash
TOKEN='発行したトークン'

curl -X DELETE http://localhost/api/v1/books/1 \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

## テスト・コード整形

```bash
sail artisan test              # テスト実行
sail artisan test --coverage   # カバレッジ付き
sail bin pint --test           # コード整形チェック
```

### テストの状況

- テスト: 177件（基本機能・応用機能の両方）
- カバレッジ: 91.5%
- 外部API（Google Books）のテストは `Http::fake()` でモック化しています
- バッチのテストは `Carbon::setTestNow` で日付を固定しているため、実行する日によって結果は変わりません
- Sanctumのテストは `Sanctum::actingAs` でトークン認証を再現しています

### テストの種類

| 分類 | 主な内容 |
|---|---|
| モデル（Unit） | リレーション、平均評価・レビュー件数の算出 |
| 書籍・レビュー・ジャンル | 登録・更新・削除、バリデーション、認可（他人は403） |
| お気に入り・いいね | 追加→解除→再追加のトグル |
| ランキング | 平均評価の降順、同点時の並び、10件まで |
| 認証 | 会員登録・ログイン・ログアウト |
| 公開API | 一覧・詳細・登録・更新・削除、Sanctum認証（401・403） |
| 検索・並び替え | キーワード・ジャンル・並び順4種、条件の引き継ぎ |
| ISBN検索 | 成功・400・404・429・500、APIキーの有無 |
| マイ読書レポート | 4種類の統計、他人のレビューを含めない |
| 読書計画 | 作成・期日変更・読了・削除、状態遷移、認可 |
| 通知・バッチ | リマインダー3種、期限切れ化、既読化 |

## 日次バッチ（読書計画の期限切れ化・リマインダー通知）

Console Command `reading-plans:process` を、毎日20時（日本時間）に実行するよう `app/Console/Kernel.php` に登録しています。処理の順番は次のとおりです。

1. 期日を過ぎた進行中の計画を「期限切れ」にする（期日が今日の計画は進行中のまま）
2. リマインダー通知を送る
   - 期日の3日前・当日: 進行中の計画が対象
   - 期日の3日後: 期限切れの計画のみが対象

### 手動で実行する（動作確認用）

```bash
sail artisan reading-plans:process
```

実行後に「期限切れにした計画: N件」「送信したリマインダー: N件」が表示されます。通知はブラウザの「通知一覧」（ヘッダーのベルアイコン）で確認できます。

初期データから通知を作り直す場合は、次の順に実行します。

```bash
sail artisan migrate:fresh --seed
sail artisan reading-plans:process
```

### スケジュールの登録を確認する

```bash
sail artisan schedule:list
```

これは登録の確認だけで、実行はされません。

### 自動で実行する

本番環境では、サーバー側で `php artisan schedule:run` を毎分呼び出す設定（cron）が必要です。開発環境では、次のコマンドを起動したままにすると、時刻になったタイミングで自動実行されます。

```bash
sail artisan schedule:work
```

## ISBN検索（Google Books API連携）

書籍の登録・編集画面で、13桁のISBNを入力して検索すると、Google Books API から書籍情報を取得して、フォームに自動入力します。通信にはLaravel標準のHTTPクライアントを使っています。

### 設定

接続先URL・タイムアウト（秒）・APIキーは `.env` で管理しています（`.env.example` に項目があります）。APIキーは任意で、`GOOGLE_BOOKS_API_KEY` に値があるときだけ、Google Books へのリクエストにキーを付けます。キーの実際の値はGitに含めません。

```
GOOGLE_BOOKS_API_URL=https://www.googleapis.com/books/v1/volumes
GOOGLE_BOOKS_TIMEOUT=5
GOOGLE_BOOKS_API_KEY=
```

### エンドポイント

`GET /books/isbn/{isbn}`（ログイン必要）

| 状況 | ステータス | レスポンス |
|---|---|---|
| 取得成功 | 200 | `title`・`author`・`published_date`・`description`・`image_url` |
| 13桁でない | 400 | `{"error": "ISBNは13桁で入力してください。"}` |
| 該当する書籍がない | 404 | `{"error": "書籍が見つかりませんでした。"}` |
| 利用上限（クォータ）の超過 | 429 | `{"error": "Google Books API のクォータを超過しました。.env に GOOGLE_BOOKS_API_KEY を設定してください。"}` |
| 通信エラー・タイムアウト・API側の失敗（429以外） | 500 | `{"error": "API通信エラーが発生しました。"}` |

### 注意

APIキーなしでも動作しますが、Google Books 側の1日あたりの利用上限に達すると、取得できずに429が返ることがあります。その場合は、Google Cloud でAPIキーを取得し、`.env` の `GOOGLE_BOOKS_API_KEY` に設定してください。テストでは `Http::fake()` で通信をモック化しているため、上限の影響は受けません。

## 要件に定めがなく、こちらで判断した点

要件シート・ヒアリングで指定がなかった点は、次のように判断して実装しています。

### 通知

- 通知を既読にしたときのフラッシュメッセージは「通知を既読にしました。」とする

### マイ読書レポート

- 基本サマリー（総レビュー数・平均評価）と評価分布は、同じ書籍に複数のレビューがあっても、すべてのレビューを数える（総レビュー数と評価分布の合計が一致するため）
- 高評価書籍TOP5だけは、書籍ごとに最新のレビュー1件の評価を使い、1冊につき1回だけ表示する。作成日時が同じ場合は、IDが大きいレビューを最新とする。評価が同じ場合は、書籍IDの小さい順に並べる
- ジャンル別評価傾向TOP5は、複数のジャンルが付いた書籍のレビューを、付いているすべてのジャンルに数える。平均評価が同じ場合は、ジャンルIDの小さい順に並べる

### ISBN検索

- エラー時の文言は、上の「ISBN検索」の「エンドポイント」の表のとおり

## ER図

```mermaid
erDiagram
    users ||--o{ books : "登録する"
    users ||--o{ reviews : "投稿する"
    users ||--o{ favorites : "お気に入り登録"
    users ||--o{ review_likes : "いいねする"
    books ||--o{ reviews : "持つ"
    books ||--o{ favorites : "登録される"
    books ||--o{ book_genre : "分類される"
    genres ||--o{ book_genre : "分類する"
    reviews ||--o{ review_likes : "いいねされる"
    users ||--o{ reading_plans : "計画する"
    books ||--o{ reading_plans : "計画される"
    users ||--o{ notifications : "通知を受け取る"

    users {
        bigint id PK
        string name
        string email UK
        string password
    }
    genres {
        bigint id PK
        string name UK
    }
    books {
        bigint id PK
        string title
        string author
        string isbn UK "13桁"
        date published_date "nullable"
        text description "nullable"
        string image_url "nullable"
        bigint user_id FK
    }
    book_genre {
        bigint id PK
        bigint book_id FK
        bigint genre_id FK
    }
    reviews {
        bigint id PK
        bigint book_id FK
        bigint user_id FK
        tinyint rating "1〜5"
        text comment "nullable"
    }
    favorites {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
    }
    review_likes {
        bigint id PK
        bigint user_id FK
        bigint review_id FK
    }
        reading_plans {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
        date target_date
        string status "in_progress / completed / expired"
        date completed_at "nullable"
    }
    notifications {
        char id PK "uuid"
        string type
        string notifiable_type
        bigint notifiable_id
        text data "timing・title・body"
        timestamp read_at "nullable"
    }
```

- `book_genre` は (book_id, genre_id)、`favorites` は (user_id, book_id)、`review_likes` は (user_id, review_id) の組み合わせが一意です。
- 書籍を削除すると、紐付くレビュー・お気に入り・ジャンル紐付けも削除されます。レビューを削除すると、紐付くいいねも削除されます。
- 書籍を削除すると、紐付く読書計画も削除されます。ユーザーを削除した場合も、そのユーザーの読書計画が削除されます。
- `notifications` と `personal_access_tokens`（Sanctumのトークン）は、Laravel標準のテーブルです。

## 作成者

田上 香織
