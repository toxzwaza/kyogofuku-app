# 岡山LP（イベント53）：予約ボタンの文言・FV で予約・会場画像で地図

- 作成：2026-12-16（ブランチ `toxzwaza/okayama-lp-cta-links`、元は main `c327f11`）
- 対象：https://kyogofuku-event.com/event/reservation_YXQI0tXHmC（イベントID 53。開催は 12/19〜）
- まだ本番には入れていない（push・マージ・デプロイは村上さんの承認後）

---

## ① 差分の説明

### 先に分かったこと（本番を読み取りだけで確認）

| 場所 | 本番の今の文言 | 今回のあと（岡山だけ） |
|---|---|---|
| ページ途中の予約ボタン | 「空き状況を確認して予約」（全LP。6b9b390 / 12/12 で反映済み） | 変わらない |
| 下の固定バー | 「空きを見て予約」（全LP。c6eb958 / 12/13） | **「空き状況を確認して予約」** |
| メニューの「WEB来店予約」 | そのまま | そのまま |

taskboard page-425 にある「予約する／空き枠を確認」は古い記述で、本番にはもう無い。

### 入れたもの（3つ）

1. **予約ボタンの文言**（岡山だけ）：固定バーを「空き状況を確認して予約」にする。長いので、そのイベントのときだけボタンを少し広げ、文字を小さめにして1行に収める（390px で 13.65px、320px で 12px）
2. **FV（1枚目・画像ID 833）を押すと予約フォームが開く**（キーボードの Enter／Space も可）。受付が終わったあとは開かない
3. **会場画像（2枚目・画像ID 773）の各会場の部分を押すと Google マップが新しいタブで開く**
   - 1枚に3会場が載っているので、会場ごとに押せる範囲を重ねた（下の after_venue_areas の赤い点線。本番では線は出ない）
   - 地図の URL は会場マスタの「会場名＋住所」から作る（住所だけだと城東店が別の店で出たため）
     - 上段左：京呉服好一 岡山店（会場1）／上段右：京呉服好一 城東店（会場9）／下段：岡山プラザホテル 2F 吉備の間（会場17）

### しくみ（他のLPに影響しない形）

- 新しい設定ファイル `config/lp_event_overrides.php` に **イベント53の行だけ** を書いた。行のないイベントは今までとまったく同じ
- `app/Support/LpEventOverrides.php`：設定を読んで、画面に渡す値（文言・画像ごとの動き・地図URL）を作る。イベントに付いていない会場・住所が空の会場は出さない
- `app/Http/Support/EventInertiaViewFactory.php`：公開LPの画面に `lpOverrides` を足す（1行）
- `resources/js/Pages/Event/Show.vue`：`lpOverrides` があるときだけ文言を差し替え、画像に押せる仕掛けを付ける
- テスト `tests/Feature/EventLp/LpEventOverridesTest.php`（4件）
- DB・管理画面・migration の変更はない。画像の削除・並べ替えもしていない

---

## ② 試験の結果

- `tests/Feature/EventLp`：49件すべて成功
- 全体のテスト：今回の4件を足して 685件成功。落ちる31件（OverviewShopScope・PublicEventController・Authentication など）は、元の `c327f11` でも同じく落ちるもので、今回とは関係ない
- ローカル（テスト用DBに本番と同じ画像・会場・枠を入れたイベント53）でブラウザ確認（幅390px）：
  - 途中のボタン2つと固定バーが「空き状況を確認して予約」になる
  - FV を押すと予約フォームが開く
  - 3会場それぞれを押すと Google マップが新しいタブで開き、正しい店が出る（京呉服好一(株) 城東店・京呉服好一（株）岡山店・岡山プラザホテル）

| 内容 | 変更前（本番） | 変更後（ローカル） |
|---|---|---|
| ページ上部 | before_top_sp390.jpg | after_top_sp390.jpg |
| 予約ボタン・固定バー | before_cta_sp390.jpg | after_cta_sp390.jpg |
| FV を押したあと | — | after_fv_click_form_sp390.jpg |
| 会場画像の押せる範囲（確認用に赤い点線を表示） | — | after_venue_areas_sp390.jpg |

※ 変更前の写真を撮るため本番の公開ページを1回開いたので、アクセス計測に1件入っている可能性がある。

---

## ③ 本番反映の手順と戻す手順

共通のきまりは `docs/本番反映_共通手順_event_app.md`。特に次の2つを守る：

- **artisan は必ず `docker exec -u www-data event_app php artisan …`**（root で動かすと 500 エラーになる）
- **再起動は `docker restart event_app`。`docker compose restart app`・`docker compose down`・`build`・`rm` は使わない**

### 反映の前に確かめること

- このブランチを PR で main にマージしてから反映する（本番は main を pull する）
- 本番に入っていない main のコミットも一緒に入る。`git log HEAD..origin/main` で中身を見る
  - `package.json` が変わっていれば `npm ci` も要る（下の手順はいつも `npm ci` する形）
  - `database/migrations` が増えていれば、DB のバックアップを取ってから `migrate --force`。12月分の最後は `2026_12_12_120000_add_schedule_mismatch_url_to_events_table`（予約フォームの「日程が合わない方」のリンク。本番の画面に出ているのでおそらく反映済み。`migrate:status` で確かめる）

### 反映

```bash
ssh kyogofuku

# 1. 控え（戻すときに使う）
PREV_HEAD=$(docker exec event_app git rev-parse HEAD); echo "PREV_HEAD=$PREV_HEAD"
docker exec event_app sh -c 'rm -rf /tmp/build_prev && cp -a public/build /tmp/build_prev'   # 今のビルドの控え
docker exec event_app git status --short                      # 何も出ないはず
docker exec event_app git fetch origin
docker exec event_app git log --oneline HEAD..origin/main     # 取り込むコミット
docker exec event_app git diff --stat HEAD origin/main -- database/migrations package.json package-lock.json composer.lock
docker exec -u www-data event_app php artisan migrate:status | tail -5

# 2. 反映
docker exec event_app git -c user.name="event_app deploy" -c user.email="deploy@localhost" \
  pull --no-rebase --no-edit origin main
docker exec event_app sh -c 'npm ci && npm run build'
# （migration が増えていたときだけ：DBバックアップのあと docker exec -u www-data event_app php artisan migrate --force）

docker exec -u www-data event_app php artisan optimize:clear
docker exec -u www-data event_app php artisan route:cache
docker exec -u www-data event_app php artisan view:cache
docker restart event_app
docker exec -u www-data event_app php artisan config:clear
docker exec -u www-data event_app php artisan config:cache   # 新しい config/lp_event_overrides.php を読み込む

# 3. 確認
docker exec event_app sh -c 'find storage bootstrap/cache ! -user www-data | head'   # 何も出ないはず
curl -sI https://kyogofuku-event.com/login | head -1                                 # 200
curl -sI https://kyogofuku-event.com/event/reservation_YXQI0tXHmC | head -1          # 200
docker exec event_app sh -c 'tail -50 storage/logs/laravel.log'
```

スマホで岡山LPを開き、固定バーの文言・FV を押して予約フォーム・会場3つの地図を確かめる。ほかのLPを1つ開き、固定バーが「空きを見て予約」のままで画像を押しても何も起きないことも確かめる。

500 エラーが出たら（root で作られたファイルがあるとき）：

```bash
docker exec event_app chown -R www-data:www-data storage bootstrap/cache
```

### 戻す手順

**一部だけ止める**（岡山の文言・画像リンクだけ元に戻す。ほかの反映はそのまま）：
`config/lp_event_overrides.php` の `53 => [...]` の行を消して main に入れ、上と同じ手順で反映する（config:cache まで）。画面のしくみは残るが、設定がなければ何もしない。

**まるごと戻す**（反映前のコミットとビルドに戻す）：

```bash
docker exec event_app git reset --hard "$PREV_HEAD"
docker exec event_app sh -c 'rm -rf public/build && cp -a /tmp/build_prev public/build'   # ビルドの控えを戻す（npm ci && npm run build でもよい）
docker exec -u www-data event_app php artisan optimize:clear
docker exec -u www-data event_app php artisan route:cache
docker exec -u www-data event_app php artisan view:cache
docker restart event_app
docker exec -u www-data event_app php artisan config:clear
docker exec -u www-data event_app php artisan config:cache
docker exec event_app sh -c 'find storage bootstrap/cache ! -user www-data | head'
```

（migration を流したときは、戻す前に村上さんに相談する。今回の変更そのものには migration はない。）

### あとで気をつけること

- 画像ID 833（FV）・773（会場）を管理画面で消したり差し替えたりすると、リンクが外れる（エラーにはならない）。差し替えたら設定の ID を新しいものに直す
- 会場画像の作りが変わったら、押せる範囲（`areas` の %）も直す
- 会場マスタの名前・住所を変えると地図の検索語も変わる
- ほかのLPにも同じ文言を入れたくなったら、設定にそのイベントの行を足すだけでよい
