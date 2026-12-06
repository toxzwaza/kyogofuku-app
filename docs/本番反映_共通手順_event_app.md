# 本番反映の共通手順（イベントLP・コンテナ event_app）

- 対象：https://kyogofuku-event.com（VPS の ssh の別名 `kyogofuku`、コンテナ `event_app`）
- 作成：2026-12-06（12/6 の反映で起きた約10秒の 500 エラーを受けて作成）
- 正本の手順書：CC_会社 `_Company/02_京呉服平田/02_インフラ/VPS/160.251.139.12_共用本番/デプロイ手順書_event-reserve.md`
  （このファイルは、リポジトリの中の各「本番デプロイ計画」が守る共通のきまりをまとめたもの。正本の手順書にも同じ内容を足すこと）

---

## 守ること

1. **コンテナを消さない**。`docker compose down`・`build`・`rm` は使わない。`docker compose exec app` も使わない（`docker exec event_app …`・`docker restart event_app` を使う）
2. **コンテナの中の `.git` と `.env` が本番の正本**。git pull・migrate・npm build はコンテナ `event_app` の中で行う
3. **migrate の前に DB のバックアップを取る**
4. **artisan のキャッシュ作成・削除は、必ず Web サーバーの利用者（www-data）で動かす**：`docker exec -u www-data event_app php artisan …`（下の「キャッシュ作成は www-data で」）
5. **pull でマージのコミットができるときは、作成者名を付ける**：`git -c user.name=… -c user.email=… pull …`（下の「git pull」）
6. 本番への書き込み（push・pull・migrate・build・restart）は村上さんの承認のあとに行う

---

## キャッシュ作成は www-data で

`docker exec event_app …` は何も付けないと **root（管理者）** で動く。root で `view:cache` などを動かすと、
`storage/framework/views` などに作られたファイルの持ち主が root になり、Web サーバー（www-data）が書き込めずに **500 エラー** になる。

> **起きたこと（2026-12-06）**：`php artisan view:cache` を root で動かしたため、約10秒 500 エラーになった。
> `chown -R www-data:www-data storage/framework/views` で直した。

対象のコマンド（`storage` や `bootstrap/cache` にファイルを作る・消すもの）は、すべて `-u www-data` を付ける：

```bash
docker exec -u www-data event_app php artisan optimize:clear
docker exec -u www-data event_app php artisan route:cache
docker exec -u www-data event_app php artisan view:cache
docker exec -u www-data event_app php artisan config:clear
docker exec -u www-data event_app php artisan config:cache
# ほかに optimize・event:cache・view:clear・route:clear・cache:clear なども同じ
```

### root で動かしてしまったとき（500 エラーが出たとき）の直し方

慌てず、次の1行で持ち主を www-data に戻す（`storage` の下の views・cache・sessions・logs と `bootstrap/cache` をまとめて直す）：

```bash
docker exec event_app chown -R www-data:www-data storage bootstrap/cache
```

直ったかの確認：

```bash
docker exec event_app sh -c 'find storage bootstrap/cache ! -user www-data | head'   # 何も出なければよい
curl -sI https://kyogofuku-event.com/login | head -1                               # 200
```

> `migrate`・`tinker` などを root で動かしたときも、`storage/logs` の中のログが root の持ち主で作られることがある。
> 反映の最後に上の `find` で確かめ、何か出たら上の `chown` を流す。
>
> `-u www-data` で動かした artisan が `Permission denied`（書き込めない）で止まったときは、前に root で作られたファイルが残っている。
> 先に上の `chown` を流してから、もう一度 `-u www-data` で動かす（root に戻して動かさない）。

---

## git pull

本番のコンテナの git には **作成者名（user.name・user.email）が設定されていない**。
本番が main から分かれているときは、pull で **マージのコミット** ができるので、作成者名がないと pull が止まる。
次の形で、その場だけ作成者名を付けて pull する（設定ファイルには残らない）：

```bash
docker exec event_app git -c user.name="event_app deploy" -c user.email="deploy@localhost" \
  pull --no-rebase --no-edit origin main
docker exec event_app git log --oneline -3
```

早送り（マージのコミットができない pull）のときに付けても害はないので、いつも付けてよい。

---

## 2026-12-06 時点の本番の状態と、次に main を反映するとき

**今の本番は main から分かれている。**

- 本番の HEAD：`2482a63`
  - `798e2bd` に、PR #37 のコミット `776e0be`（社内用の画面では社内共通 GTM を読まない）**だけ** を cherry-pick（1つだけ取り込むこと）したもの
  - `2482a63` は本番のコンテナの中にしかない（GitHub にはない）
- そのため、次に main を反映するときは：
  1. **マージのコミットができる**（早送りにならない）。上の「git pull」の形（`-c user.name=… -c user.email=…`・`--no-rebase --no-edit`）で pull する
     - `776e0be` と同じ変更が両方にあるので、ふつうはぶつからない（コンフリクトしない）。もしぶつかったら `docker exec event_app git merge --abort` で元に戻し、村上さんに相談する
  2. **PR #36（名簿の「QRで探す」）も入る**。`package.json`・`package-lock.json` が変わっているので、**`npm ci` と `npm run build` の両方が要る**
  3. PR #38（宛名ラベル）も入る。`routes/web.php` も変わるので `route:cache` を作り直す
  4. migration・composer の変更はない（2026-12-06 時点の main `f98a76f` で確認）

### 次に main を反映するときの手順（見本）

```bash
ssh kyogofuku

# 1. 現状確認（ロールバック先を記録）
PREV_HEAD=$(docker exec event_app git rev-parse HEAD); echo "PREV_HEAD=$PREV_HEAD"   # 2482a63… のはず
docker exec event_app git status --short                                            # 何も出ないはず
docker exec event_app git fetch origin
docker exec event_app git log --oneline HEAD..origin/main                           # 取り込まれるコミットを確かめる

# 2. 反映
docker exec event_app git -c user.name="event_app deploy" -c user.email="deploy@localhost" \
  pull --no-rebase --no-edit origin main
docker exec event_app git log --oneline -3                                          # 一番上がマージのコミット

docker exec event_app sh -c 'npm ci && npm run build'

docker exec -u www-data event_app php artisan optimize:clear
docker exec -u www-data event_app php artisan route:cache
docker exec -u www-data event_app php artisan view:cache
docker restart event_app
docker exec -u www-data event_app php artisan config:clear
docker exec -u www-data event_app php artisan config:cache

# 3. 確認
docker exec event_app sh -c 'find storage bootstrap/cache ! -user www-data | head'  # 何も出ないはず（出たら chown）
curl -sI https://kyogofuku-event.com/login | head -1                                # 200
docker exec event_app sh -c 'tail -50 storage/logs/laravel.log'
```

### ロールバック

```bash
docker exec event_app git reset --hard "$PREV_HEAD"
docker exec event_app sh -c 'npm ci && npm run build'
docker exec -u www-data event_app php artisan optimize:clear
docker restart event_app
docker exec -u www-data event_app php artisan config:clear
docker exec -u www-data event_app php artisan config:cache
```
