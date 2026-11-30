<?php

namespace Tests\Feature\Admin;

use App\Models\Meibo\MeiboLabel;
use App\Models\Meibo\MeiboPerson;
use App\Services\Meibo\MeiboImoutoImporter;
use App\Services\Meibo\SimpleXlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * R11成人顧客妹の取り込み（meibo:import-r11-imouto）。表・人はすべて架空。
 * 同じ人（氏名が同じで、電話が一致か 2 項目以上が一致）は出所 H_R11妹 を足し、ほかは新規。全員にラベル「R11成人顧客妹」。
 */
class MeiboImoutoImportTest extends TestCase
{
    use RefreshDatabase;

    public $mockConsoleOutput = false;

    private string $tmp;

    private const HEADER = ['宛名氏名', '郵便番号', '都道府県', '住所', '電話'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/meibo_imouto_test_' . uniqid();
        mkdir($this->tmp);
        config(['meibo.backup_dir' => $this->tmp . '/backup', 'meibo.backup_keep_days' => 30, 'meibo.data_source' => 'db']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    /** 見出し＋行（宛名氏名・郵便番号・都道府県・住所・電話）の CSV（UTF-8・BOM 付き） */
    private function csv(array $rows): string
    {
        $path = $this->tmp . '/imouto_' . uniqid() . '.csv';
        $fh = fopen($path, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, self::HEADER);
        foreach ($rows as $r) {
            fputcsv($fh, [$r['name'], $r['zip'] ?? '', $r['pref'] ?? '', $r['address'] ?? '', $r['tel'] ?? '']);
        }
        fclose($fh);

        return $path;
    }

    private function existing(string $code, array $over = []): MeiboPerson
    {
        return MeiboPerson::factory()->create($over + [
            'master_code' => $code, 'source_versions' => 'G_R11', 'merge_count' => 1,
            'kana' => null, 'tel' => null, 'mobile' => null, 'zip' => '910-0000', 'address' => '福井市どこか0-0',
        ]);
    }

    private function import(string $file, array $opts = []): array
    {
        $buf = new BufferedOutput();
        $code = Artisan::call('meibo:import-r11-imouto', ['file' => $file] + $opts, $buf);

        return [$code, $buf->fetch()];
    }

    private function labelCount(): int
    {
        return DB::table('meibo_label_person as lp')->join('meibo_labels as l', 'l.id', '=', 'lp.label_id')->where('l.name', MeiboLabel::R11_IMOUTO)->count();
    }

    /** 判定に使う架空の名簿と表 */
    private function scenario(): array
    {
        $byTel = $this->existing('M000010', ['name' => '架空　花子', 'tel' => '0776-00-0001', 'zip' => '910-0001', 'address' => '福井市架空町1-2-3']);
        $byTwo = $this->existing('M000011', ['name' => '架空　凛', 'zip' => '910-0002', 'address' => '福井市架空町5-6']);
        $nameOnly = $this->existing('M000012', ['name' => '架空　結衣', 'zip' => '910-0003', 'address' => '福井市架空町7-8']);
        $oneItem = $this->existing('M000013', ['name' => '架空　陽菜', 'zip' => '910-0004', 'address' => '福井市架空町9-9']);
        $file = $this->csv([
            // 電話が一致 → 同じ人。住所が変わっている → 新しくする
            ['name' => '架空 花子', 'zip' => '910-0099', 'pref' => '福井県', 'address' => '福井市新町4-4', 'tel' => '0776-00-0001'],
            // 郵便・住所が一致 → 同じ人。携帯が増える
            ['name' => '架空　凛', 'zip' => '9100002', 'address' => '福井市架空町５－６', 'tel' => '090-0000-0002'],
            // 氏名だけ一致 → 新規（同姓同名の別人）
            ['name' => '架空　結衣', 'zip' => '910-0300', 'address' => '福井市別町1-1'],
            // 氏名と郵便だけ一致 → 新規（同姓同名の別人）
            ['name' => '架空　陽菜', 'zip' => '910-0004', 'address' => '福井市別町2-2'],
            // 名簿にいない → 新規
            ['name' => '架空　新人', 'zip' => '920-0001', 'address' => '金沢市架空町3-3', 'tel' => '076-000-0005'],
        ]);

        return [$file, $byTel, $byTwo, $nameOnly, $oneItem];
    }

    public function test_judges_same_and_new_adds_source_and_labels_everyone(): void
    {
        [$file, $byTel, $byTwo, $nameOnly, $oneItem] = $this->scenario();
        $codesBefore = MeiboPerson::orderBy('id')->pluck('master_code')->all();

        [$code, $out] = $this->import($file);
        $this->assertSame(0, $code, $out);

        $t = $byTel->fresh();
        $this->assertSame('M000010', $t->master_code);
        $this->assertSame('G_R11/' . MeiboImoutoImporter::SOURCE, $t->source_versions);
        $this->assertSame(2, (int) $t->merge_count);
        $this->assertSame('福井市新町4-4', $t->address);
        $this->assertSame('910-0099', $t->zip);

        $r = $byTwo->fresh();
        $this->assertStringContainsString(MeiboImoutoImporter::SOURCE, $r->source_versions);
        $this->assertSame('090-0000-0002', $r->mobile);

        // 氏名だけ・1 項目だけ一致の人は触らない
        $this->assertSame('G_R11', $nameOnly->fresh()->source_versions);
        $this->assertSame('G_R11', $oneItem->fresh()->source_versions);

        // 新規 3 人：統合ID は既存の最大＋1 から。既存の統合ID は動かない
        $new = MeiboPerson::where('source_versions', MeiboImoutoImporter::SOURCE)->orderBy('master_code')->get();
        $this->assertSame(['M000014', 'M000015', 'M000016'], $new->pluck('master_code')->all());
        $this->assertSame($codesBefore, MeiboPerson::whereIn('id', [$byTel->id, $byTwo->id, $nameOnly->id, $oneItem->id])->orderBy('id')->pluck('master_code')->all());
        $notes = $new->pluck('dm_note', 'name')->all();
        $this->assertSame(MeiboImoutoImporter::NOTE_SAME_NAME, $notes['架空 結衣']);
        $this->assertSame(MeiboImoutoImporter::NOTE_SAME_NAME, $notes['架空 陽菜']);
        $this->assertSame('', $notes['架空 新人']);
        $this->assertSame('石川県', $new->firstWhere('name', '架空 新人')->pref);
        $this->assertNull($new->first()->seijin_year);

        // 5 行全員にラベル
        $this->assertSame(5, $this->labelCount());
        $this->assertSame(7, MeiboPerson::count());
        // バックアップを先に取った
        $this->assertNotEmpty(File::glob($this->tmp . '/backup/*'));
        // 出力に氏名・電話・住所は出さない
        $this->assertStringNotContainsString('架空', $out);
        $this->assertStringNotContainsString('0776', $out);
    }

    public function test_dry_run_writes_nothing(): void
    {
        [$file, $byTel] = $this->scenario();
        $before = DB::table('meibo_persons')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        [$code, $out] = $this->import($file, ['--dry-run' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertSame($before, DB::table('meibo_persons')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertSame(0, DB::table('meibo_labels')->count());
        $this->assertSame(0, DB::table('meibo_label_person')->count());
        $this->assertFalse(is_dir($this->tmp . '/backup'));

        $s = app(MeiboImoutoImporter::class)->run($file, false)['stat'];
        $this->assertSame([2, 3, 1, 1, 0, 5, 4, 7], [
            $s['same'], $s['new'], $s['new_same_name'], $s['new_one_item'], $s['stopped'], $s['label_new'], $s['persons_before'], $s['persons_after'],
        ]);
    }

    public function test_second_run_adds_no_one(): void
    {
        [$file] = $this->scenario();
        $this->import($file);
        $count = MeiboPerson::count();
        $sources = MeiboPerson::orderBy('id')->pluck('source_versions')->all();

        $s = app(MeiboImoutoImporter::class)->run($file, true)['stat'];

        $this->assertSame(0, $s['new']);
        $this->assertSame(0, $s['stopped']);
        $this->assertSame(5, $s['same_already']);
        $this->assertSame($count, MeiboPerson::count());
        $this->assertSame($sources, MeiboPerson::orderBy('id')->pluck('source_versions')->all());
        $this->assertSame(5, $this->labelCount());
    }

    public function test_two_matching_people_stop_the_row_until_picked(): void
    {
        $a = $this->existing('M000020', ['name' => '架空　双葉', 'tel' => '0776-00-0007', 'zip' => '910-0007', 'address' => '福井市甲1-1']);
        $b = $this->existing('M000021', ['name' => '架空　双葉', 'tel' => '0776-00-0007', 'zip' => '910-0008', 'address' => '福井市乙2-2']);
        $file = $this->csv([['name' => '架空　双葉', 'zip' => '910-0009', 'address' => '福井市丙3-3', 'tel' => '0776-00-0007']]);

        [$code, $out] = $this->import($file);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('M000020', $out);
        $this->assertStringContainsString('M000021', $out);
        $this->assertStringNotContainsString('架空', $out);
        $this->assertSame(2, MeiboPerson::count());
        $this->assertSame(0, $this->labelCount());

        // 行番号は見出しを 1 行目として 2
        [$code] = $this->import($file, ['--pick' => ['2=M000021'], '--no-backup' => true]);
        $this->assertSame(0, $code);
        $this->assertSame('G_R11', $a->fresh()->source_versions);
        $this->assertStringContainsString(MeiboImoutoImporter::SOURCE, $b->fresh()->source_versions);
        $this->assertSame(1, $this->labelCount());

        // 2 回目は --pick なしでも、H_R11妹 を足した人に決まる
        $s = app(MeiboImoutoImporter::class)->run($file, false)['stat'];
        $this->assertSame([1, 0, 0], [$s['same'], $s['new'], $s['stopped']]);
    }

    public function test_pick_must_be_a_same_name_person_and_new_is_allowed(): void
    {
        $this->existing('M000030', ['name' => '架空　双葉', 'tel' => '0776-00-0007']);
        $this->existing('M000031', ['name' => '架空　双葉', 'tel' => '0776-00-0007', 'zip' => '910-0001']);
        $stranger = $this->existing('M000032', ['name' => '架空　他人']);
        $file = $this->csv([['name' => '架空　双葉', 'zip' => '910-0009', 'address' => '福井市丙3-3', 'tel' => '0776-00-0007']]);

        [$code, $out] = $this->import($file, ['--pick' => ['2=' . $stranger->master_code], '--dry-run' => true]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('氏名が同じ名簿の人ではありません', $out);

        [$code] = $this->import($file, ['--pick' => ['2=x'], '--dry-run' => true]);
        $this->assertSame(1, $code);

        [$code] = $this->import($file, ['--pick' => ['2=new'], '--no-backup' => true]);
        $this->assertSame(0, $code);
        $this->assertSame(4, MeiboPerson::count());
        $this->assertSame(MeiboImoutoImporter::NOTE_SAME_NAME, MeiboPerson::where('master_code', 'M000033')->value('dm_note'));
    }

    public function test_same_person_twice_in_file_is_stopped(): void
    {
        $file = $this->csv([
            ['name' => '架空　重複', 'zip' => '910-0001', 'address' => '福井市架空町1-1'],
            ['name' => '架空 重複', 'zip' => '9100001', 'address' => '福井市架空町１－１'],
        ]);

        $r = app(MeiboImoutoImporter::class)->run($file, true);

        $this->assertSame(2, $r['stat']['stopped']);
        $this->assertSame([2, 3], array_column($r['stopped'], 'row'));
        $this->assertSame(0, MeiboPerson::count());
    }

    public function test_missing_header_fails(): void
    {
        $path = $this->tmp . '/wrong.csv';
        file_put_contents($path, "宛名氏名,電話\n架空,0\n");

        [$code, $out] = $this->import($path, ['--dry-run' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('住所', $out);
    }

    // ---------------------------------------------------------------- xlsx（Excel のふりがな）

    /**
     * 小さな xlsx を作る。セルは [文字, ふりがな[[sb, eb, 読み], ...]]（sharedStrings に入れる）
     *
     * @param  array<int, array<int, array{0: string, 1?: array}>>  $rows
     */
    private function xlsx(array $rows): string
    {
        $path = $this->tmp . '/imouto_' . uniqid() . '.xlsx';
        $ss = [];
        $sheet = '';
        foreach ($rows as $ri => $cells) {
            $sheet .= '<row r="' . ($ri + 1) . '">';
            foreach ($cells as $ci => $cell) {
                $si = '<si><t>' . htmlspecialchars($cell[0]) . '</t>';
                foreach ($cell[1] ?? [] as [$sb, $eb, $ph]) {
                    $si .= "<rPh sb=\"{$sb}\" eb=\"{$eb}\"><t>" . htmlspecialchars($ph) . '</t></rPh>';
                }
                $ss[] = $si . '</si>';
                $sheet .= '<c r="' . chr(65 + $ci) . ($ri + 1) . '" t="s"><v>' . (count($ss) - 1) . '</v></c>';
            }
            $sheet .= '</row>';
        }
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . implode('', $ss) . '</sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheet . '</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    public function test_xlsx_reads_kana_from_excel_phonetic_and_leaves_partial_empty(): void
    {
        $file = $this->xlsx([
            [['宛名氏名'], ['郵便番号'], ['住所']],
            // 全部の字にふりがながある → フリガナ（ひらがなはカタカナにする）
            [['架空　花子', [[0, 2, 'かくう'], [3, 5, 'はなこ']]], ['910-0001'], ['福井市架空町1-1', [[0, 3, 'ふくいし']]]],
            // 姓にふりがなが無い → フリガナは空（一覧に備考）
            [['架空　凛', [[3, 4, 'りん']]], ['910-0002'], ['福井市架空町2-2']],
        ]);

        $phonetic = [];
        $table = SimpleXlsxReader::read($file, $phonetic);
        $this->assertSame('架空　花子', $table[2][0]);
        $this->assertSame('かくうはなこ', $phonetic[2][0]);

        $list = $this->tmp . '/split.csv';
        [$code, $out] = $this->import($file, ['--no-backup' => true, '--split-list' => $list]);
        $this->assertSame(0, $code, $out);

        $this->assertSame('カクウハナコ', MeiboPerson::where('name', '架空 花子')->value('kana'));
        $this->assertNull(MeiboPerson::where('name', '架空 凛')->value('kana'));
        // 住所のふりがなは住所に混ぜない
        $this->assertSame('福井市架空町1-1', MeiboPerson::where('name', '架空 花子')->value('address'));

        $this->assertSame('0600', substr(sprintf('%o', fileperms($list)), -4));
        $rows = array_map('str_getcsv', array_values(array_filter(preg_split("/\r?\n/", substr(file_get_contents($list), 3)))));
        $this->assertSame(3, count($rows));
        $this->assertSame('', $rows[1][6] ?? '');
        $this->assertNotSame('', $rows[2][6] ?? '');
    }

    public function test_xlsx_with_unsafe_parts_is_refused(): void
    {
        $path = $this->tmp . '/bad.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><workbook>&e;</workbook>');
        $zip->close();

        [$code, $out] = $this->import($path, ['--dry-run' => true]);

        $this->assertSame(1, $code);
        $this->assertStringNotContainsString('root:', $out);
    }
}
