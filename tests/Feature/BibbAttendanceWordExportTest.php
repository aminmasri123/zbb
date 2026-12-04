<?php
namespace Tests\Feature;
use App\Models\{BopRun,Dokumente,User,Projekt,Partner,Personen,PersonenIstSchueler};
use App\Services\Bop\BibbAttendanceWordTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;
class BibbAttendanceWordExportTest extends TestCase
{
    use RefreshDatabase;
    public function test_both_word_exports_end_at_the_last_participant(): void
    {
        $user=User::factory()->create();
        $project=Projekt::factory()->create(['name'=>'BOP']);
        $project->dokumente()->attach(
            Dokumente::where('export_permission', BibbAttendanceWordTemplate::A3_EXPORT_PERMISSION)->firstOrFail(),
            ['gruppen_export'=>true,'serienbrief'=>true,'sort_order'=>0]
        );
        $school=Partner::create(['name'=>'Testschule']);
        $user->projekte()->attach($project);
        $user->update(['current_team_id'=>$project->id]);
        $project->partners()->attach($school);
        $this->grantTestPermission($user,'anwesenheit.abrechnung');
        foreach([3,1,2] as $i) {
            $person=Personen::factory()->create(['typ'=>'teilnehmer','nachname'=>'Testname'.$i]);
            $project->teilnehmer()->attach($person, ['status'=>'aktiv']);
            PersonenIstSchueler::create(['person_id'=>$person->id,'schule_id'=>$school->id,'schuljahr'=>'2026','teil'=>'1','klasse'=>'7.'.(4-$i)]);
        }
        $run = BopRun::create([
            'projekt_id' => $project->id, 'partner_id' => $school->id,
            'schuljahr' => '2026/2027', 'teil' => '_all', 'status' => 'planning',
        ]);
        foreach ([
            'roll_day' => ['2026-09-07'],
            'workshop_days' => ['2026-09-08', '2026-09-09'],
            'wt_feedback' => ['2026-09-14'],
        ] as $type => $dates) {
            $run->phases()->create([
                'phase_type' => $type, 'scope_type' => 'school', 'group_mode' => 'none',
                'dates' => [...$dates, '2026-09-22'],
                'part_date_assignments' => ['1' => $dates, '2' => ['2026-09-22']],
            ]);
        }
        $scope = ['schuleIdInputBibb' => $school->id, 'schuljahrInputBibb' => '2026', 'teilInputBibb' => '1'];
        $preview = $this->actingAs($user)->postJson(route('anwesenheitsliste.POBO.bibb.preview'), $scope)
            ->assertOk()
            ->assertJsonCount(3, 'days')
            ->assertJsonPath('days.0.type', 'rolltag')
            ->assertJsonPath('days.0.date', '2026-09-07')
            ->assertJsonPath('days.1.date', '2026-09-08')
            ->assertJsonPath('days.2.date', '2026-09-09')
            ->assertJsonPath('planning.feedbackDates', ['2026-09-14']);

        foreach(['A3','A4'] as $format) {
            $response=$this->actingAs($user)->post(route('anwesenheitsliste.POBO.bibb.export.word'), $scope + [
                'exportFormat' => $format,
                'feedbackDate' => $preview->json('planning.feedbackDates.0'),
                'days' => [
                    ...array_map(fn ($date) => ['date' => $date], array_column($preview->json('days'), 'date')),
                    ['date' => '2026-05-14'], ['date' => '2026-09-19'], ['date' => '2026-09-20'],
                ],
            ])->assertOk();
            $path=$response->getFile()->getPathname();
            $zip=new ZipArchive;$zip->open($path);
            try {
                $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('word/document.xml'));
                $xp=new \DOMXPath($doc);$xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $tables=$xp->query('//w:body/w:tbl');
                $this->assertSame(5,$xp->query('./w:tr',$tables->item(0))->length);
                if($format==='A4')$this->assertSame(5,$xp->query('./w:tr',$tables->item(1))->length);
                foreach (range(0, $format === 'A4' ? 1 : 0) as $tableIndex) {
                    $names=[];
                    foreach ($xp->query('./w:tr[position()>2]/w:tc[2]', $tables->item($tableIndex)) as $cell) $names[]=trim($cell->textContent);
                    $this->assertSame(['Testname1','Testname2','Testname3'], $names);
                }
                $this->assertStringNotContainsString('${nachname',$doc->textContent);
                $this->assertMatchesRegularExpression('/07\.09\.2026.*08\.09\.2026.*09\.09\.2026.*14\.09\.2026/s', $doc->textContent);
                foreach (['14.05.2026', '19.09.2026', '20.09.2026'] as $excluded) $this->assertStringNotContainsString($excluded, $doc->textContent);
                $this->assertSame(file_get_contents(public_path('img/bop/kooperationspartner.png')),$zip->getFromName('word/media/bop-attendance-footer.png'));
            } finally {$zip->close();unlink($path);}
        }
    }
}
