<?php
namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\App;
use App\Layout;
use App\Role;
use App\Round;
use App\User;
use App\Http\Controllers\Club;
use App\Http\Controllers\Competition;
use App\Http\Controllers\CompetitionPTT;
use App\Http\Controllers\CompetitionW;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Couple;
use App\Http\Controllers\Dance;
use App\Http\Controllers\Judge;
use App\Http\Controllers\ManualResult;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View;


//if need some debug info
use Illuminate\Support\Facades\Log;

//Log::info('Start module');
//Log::debug('variable X = ', ['x' => $x]);
//Log::info('Logged in user', ['id'=>Auth::id(), 'role'=>Auth::user()->role]);


class DashboardController extends Controller
{
    /** @var CompetitionPTT|CompetitionW */
    private $tournamentHelper;

    public function console_log($data, $add_script_tags = true)
    {
        $command = 'console.log('.json_encode($data).');';
        if ($add_script_tags) {
            $command = '<script>'.$command.'</script>';
        }
        echo $command;
    }

    private function loadTournamentData()
    {
        $this->tournamentHelper = Competition::create(Cache::get('tournamentDirectory'));

        $judges = $this->tournamentHelper->getJudges();
        $this->updateJudgesDatabase($judges);
    }

    private function updateJudgesDatabase($judges)
    {
      $judgeRole = Role::where('name', 'judge')->first();
      $currentJudges = [];
    
      foreach ($judges as $judge) {
        $username = trim($judge->firstName . ' ' . $judge->lastName);
    
        if ($username == '') {
            continue;
        }
    
        $currentJudges[] = $username;
        $localJudge = User::where('username', $username)->first();
    
        if ($localJudge == null) {
            $newJudge = new User;
            $newJudge->username = $username;
            $newJudge->password = Hash::make(Str::random());
            $newJudge->firstName = $judge->firstName;
            $newJudge->lastName = $judge->lastName;
            $newJudge->judgeId = $judge->plId2;
            $newJudge->save();
            $newJudge->attachRole($judgeRole);
        }
      }
    
      // usuń sędziów których nie ma już w żadnej bazie programu
      User::whereHas('roles', function ($q) {
              $q->where('name', 'judge');
          })
          ->whereNotIn('username', $currentJudges)
          ->delete();
    }

    public function __construct()
    {
        $this->middleware('adminAuth');
        $this->middleware(function ($request, $next) {
            // uoy can use now Auth::user()
            $user = Auth::user();
            if ($user) {
                View::share('adminId', $user->id);
            } else {
                View::share('adminId', null);
            }

            View::share('baseURI', '/ptt');

            // Load data if cache exists
            $this->loadTournamentData();
            View::share('tournamentName', $this->tournamentHelper->getName());

            return $next($request);
        });
    }

    private function setJudgeStatus($judge)
    {
        $key = 'Status '.$judge->firstName.' '.$judge->lastName.','.$judge->plId;
        $status = Cache::get($key, false);
        if ($status !== false) {
            $judge->status = true;
            $judge->statusKey = $key;
            $judge->softwareVersion = @$status['softwareVersion'];
            $judge->batteryLevel = @$status['batteryLevel'];
        } else {
            $judge->status = false;
        }
    }

    public function showDashboard()
    {
        $judgeRole = Role::where('name', 'judge')->first();
        $judges = Role::find($judgeRole->id)->users()->get()->sortBy('lastName');

        foreach ($judges as $judge) {
            $judge->isInProgram = false;
            $judge->plId = $judge->judgeId;
            $this->setJudgeStatus($judge);
        }
        $mainJudge = false;
        $scrutineers = [];
        $JudgesAll = $this->tournamentHelper->getJudges(0);

        foreach ($JudgesAll as $judge) {
            $judge->isInProgram = false;
        }

        $roundsFromDB = Round::where('closed', '=', 0)->get();
        foreach ($roundsFromDB as $roundFromDB) {
            $round = $this->tournamentHelper->getRoundWithType($roundFromDB->description, $roundFromDB->type);
            if ($round !== false) {
                if ($mainJudge == false) {
                    $mainJudge = $this->tournamentHelper->getMainJudge($round->roundId);
                }
                $judgesForRound = $this->tournamentHelper->getJudges($round->roundId);
                $scrutineersForRound = $this->tournamentHelper->getScrutineers($round->roundId);
                foreach ($judges as $judge) {
                    foreach ($judgesForRound as $roundJudge) {
                        if ($judge->firstName == $roundJudge->firstName && $judge->lastName == $roundJudge->lastName) {
                            $judge->isInProgram = true;
                        }
                    }
                }
                foreach ($JudgesAll as $judge) {
                    foreach ($judgesForRound as $roundJudge) {
                        if ($judge->firstName == $roundJudge->firstName && $judge->lastName == $roundJudge->lastName) {
                            $judge->isInProgram = true;
                        } elseif ($judge->isInProgram != true) {
                            $judge->isInProgram = false;
                        }
                    }
                }
                foreach ($scrutineersForRound as $judge) {
                    $scrutineers = Arr::add($scrutineers, $judge->plId2, $judge);
                }
            }
        }

        // remove main judge from list
        if ($mainJudge == false) {// probably program isn't read or no structs closed
            $mainJudge = $this->tournamentHelper->getMainJudge(0);
        }
        if ($mainJudge) {
            foreach ($JudgesAll as $key => $judge) {
                if ($judge->firstName == $mainJudge->firstName && $judge->lastName == $mainJudge->lastName) {
                    unset($JudgesAll[$key]);
                }
            }
        }
        usort($JudgesAll, function ($a, $b): int {
            return ($a->lastName <=> $b->lastName)
            ?: ($a->firstName <=> $b->firstName);
        });
        $judges = $judges->sort(function ($a, $b) {
            return [$a->lastName, $a->firstName]
                <=> [$b->lastName, $b->firstName];
        });
        if (count($scrutineers) == 0) {
            $scrutineers = $this->tournamentHelper->getScrutineers(0);
        }
        $isInProgram = false;
        $isntInProgram = false;
        foreach ($judges as $judge) {
            if ($judge->isInProgram == true) {
                $isInProgram = true;
            } else {
                $isntInProgram = true;
            }
        }
        $filterInProgram = false;
        if ($isInProgram && $isntInProgram) {
            $filterInProgram = true;
        }
        return view('admin.dashboard')
            ->with('judges', $judges)
            ->with('judgestoPrint', $JudgesAll)
            ->with('mainJudge', $mainJudge)
            ->with('scrutineers', $scrutineers)
            ->with('filterInProgram', $filterInProgram);
    }

    public function logout()
    {
        Auth::logout();

        return redirect('admin/login')->with('flash_message', 'Wylogowano poprawnie');
    }

    public function showChangePasswordForm($userId, $flag = 0)
    {
        $user = User::find($userId);

        return view('admin.password')->with('user', $user)
            ->with('flag', $flag);
    }

    public function postChangePassword($userId, $flag = 0)
    {
        $user = User::find($userId);
        $password = request()->input('password');
        $user->password = Hash::make($password);
        $user->save();
        if ($flag == 'true') {
            return redirect('/admin');
        } else {
            return redirect('/admin/round');
        }
    }

    private function convert_pl($first)
    {
        $second = [
            "\xc4\x85" => "\x61", "\xc4\x84" => "\x41",
            "\xc4\x87" => "\x63", "\xc4\x86" => "\x43",
            "\xc4\x98" => "\x45", "\xc4\x99" => "\x65",
            "\xc5\x81" => "\x4c", "\xc5\x82" => "\X6c",
            "\xc3\xb3" => "\x6f", "\xc3\x93" => "\x4f",
            "\xc5\x9b" => "\x73", "\xc5\x9a" => "\x53",
            "\xc5\xbc" => "\x7a", "\xc5\xbb" => "\x5a",
            "\xc5\xba" => "\x7a", "\xc5\xb9" => "\x5a",
            "\xc5\x84" => "\x6e", "\xc5\x83" => "\x4e",
        ];

        return strtr($first, $second);
    }

    public function savePasswordAll()
    {
        $judgeRole = Role::where('name', 'judge')->first();
        $judges = Role::find($judgeRole->id)->users()->get();
        $password = request()->input('myPass');
        foreach ($judges as $judge) {
            $first = $this->convert_pl($judge->firstName); // change polish letter to base latin ex.: 'Ą' => 'A'
            $last = $this->convert_pl($judge->lastName);
            $judge->password = Hash::make(mb_strtolower($first[0].$last[0].$password, 'UTF-8'));
            $judge->save();
        }

        return redirect('/admin');
    }

    public function showTournamentChooser()
    {
        return view('admin.tournamentChooser');
    }

    private function resetProgramInLocalDB()
    {
        $BLOCK_TABLE_NAME = 'block';
        DB::table($BLOCK_TABLE_NAME)->truncate();
    }

    public function postTournamentChooser()
    {
        $chooseTournamentPath = 'admin/chooseTournament';
        $filePathOffset = 20;
        $tournamentDirectoryFile = request()->file('tournamentDirectoryFile');
        $tournamentDirectoryPath = request()->input('tournamentDirectoryPath');

        // reset judges
        $judgeRole = Role::where('name', 'judge')->first();
        $judges = Role::find($judgeRole->id)->users()->get();

        // reset program
        $this->resetProgramInLocalDB();

        foreach ($judges as $judge) {
            $judge->delete();
        }

        $tournamentHelper = Competition::create(Cache::get('tournamentDirectory'));

        $tournamentHelper->changeVotesFolder();

        $viewCacheFiles = glob(App::storagePath().'/framework/views/*');
        foreach ($viewCacheFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if (! empty($tournamentDirectoryPath)) {
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $tournamentDirectoryPath = @iconv('UTF-8', 'cp1250', $tournamentDirectoryPath);
            }
            Cache::forever('tournamentDirectory', $tournamentDirectoryPath);

            return redirect('/admin');
        } elseif (! empty($tournamentDirectoryFile)) {
            if ($tournamentDirectoryFile->getClientOriginalName() != 'TurniejDir.txt') {
                return redirect($chooseTournamentPath)->withErrors(['message' => 'Podany plik nie jest plikiem TurniejDir.txt']);
            }
            Cache::forever('tournamentDirectory', file_get_contents($tournamentDirectoryFile, false, null, $filePathOffset, filesize($tournamentDirectoryFile) - 22));

            return redirect('/admin');
        } else {
            return redirect($chooseTournamentPath)->withErrors(['message' => 'Wybierz ścieżkę.']);
        }
    }

    private function getProgramItems(array $compressedProgram): array
    {
        $programItems = [];
        $executionGroups = [];
    
        foreach ($compressedProgram as $index => $programRound) {
    
            $group = $programRound->executionGroup ?? null;
    
            if ($group !== null) {
    
                if (!isset($executionGroups[$group])) {
    
                    $executionGroups[$group] = count($programItems);
    
                    $programItems[] = [
                        'executionGroup' => $group,
                        'rounds' => [],
                    ];
                }
    
                $itemIndex = $executionGroups[$group];
    
            } else {
    
                $itemIndex = count($programItems);
    
                $programItems[] = [
                    'executionGroup' => null,
                    'rounds' => [],
                ];
            }
    
            $programRound->lp = $itemIndex + 1;
    
            $programItems[$itemIndex]['rounds'][$index] = $programRound;
        }
    
        // Kolejność kategorii wewnątrz połączonego punktu
        foreach ($programItems as &$item) {
    
            uasort($item['rounds'], function ($a, $b) {
    
                return [
                    $a->executionSlot,
                    $a->floor,
                    $a->id,
                ] <=> [
                    $b->executionSlot,
                    $b->floor,
                    $b->id,
                ];
            });
        }
    
        unset($item);
    
        return $programItems;
    }

    private function getCompressedProgram()
    {
        $mainRounds = Round::orderBy('id')->get();
        $rounds = [];
    
        // Grupowanie rekordów w poszczególne rundy
        foreach ($mainRounds as $index => $round) {
    
            $key = serialize([
                $round->description,
                $round->floor ?? 'AB',
                $round->executionGroup ?? null,
                $round->executionSlot ?? 1,
            ]);
    
            if (!isset($rounds[$key])) {
                $rounds[$key] = [
                    'round' => clone $round,
                    'indexes' => [],
                ];
            }
    
            $rounds[$key]['indexes'][] = $index;
        }
    
        // Ustalenie zakresu ręcznego order
        $firstIndex = PHP_INT_MAX;
        $lastIndex = 0;
    
        $compressedProgram = [];
    
        foreach ($rounds as $item) {
    
            $programRound = $item['round'];
            $dances = [];
    
            foreach ($item['indexes'] as $index) {
    
                $round = $mainRounds[$index];
    
                $order = '';
                $dances[] = [
                    'dance'          => $round->dance,
                    'closed'         => $round->closed,
                    'danceId'        => $round->id,
                    'order'          => $round->danceOrder ?? '',
                    'presentationId' => $round->presentationId,
                    'groups'         => $round->groups,
                ];
            }
    
            $programRound->dances = $dances;
    
            // Parametry wykonania rundy
            $programRound->floor = $programRound->floor ?? 'AB';
            $programRound->executionGroup = $programRound->executionGroup ?? null;
            $programRound->executionSlot = $programRound->executionSlot ?? 1;
    
            // Pierwsze wykonanie muzyczne danej rundy
            $presentationIds = array_filter(
                array_column($dances, 'presentationId'),
                fn($id) => $id !== null
            );
    
            $programRound->firstPresentationId = !empty($presentationIds)
                ? min($presentationIds)
                : null;
    
            // Rozpoznanie finału
            $description = mb_strtoupper(
                $programRound->description ?? '',
                'UTF-8'
            );
    
            $alternativeDescription = mb_strtoupper(
                $programRound->alternative_description ?? '',
                'UTF-8'
            );
    
            $programRound->isFinal =
                str_starts_with($description, 'FIN') ||
                str_contains($description, 'WSTĘPNA') ||
                str_contains($alternativeDescription, 'OCEN');
    
            $compressedProgram[] = $programRound;
        }
    
        // Sortowanie rund według wykonań muzycznych,
        // jeżeli cały program posiada presentationId
        $hasPresentations = !empty($compressedProgram);
    
        foreach ($compressedProgram as $round) {
            if ($round->firstPresentationId === null) {
                $hasPresentations = false;
                break;
            }
        }
    
        if ($hasPresentations) {
    
            usort($compressedProgram, function ($a, $b) {
    
                return [
                    $a->firstPresentationId,
                    $a->executionSlot,
                    $a->id,
                ] <=> [
                    $b->firstPresentationId,
                    $b->executionSlot,
                    $b->id,
                ];
            });
        }
    
        return $compressedProgram;
    }

    private function isBasicRoundInProgram($roundId, $program)
    {
        $round = $this->tournamentHelper->getRound(intval($roundId));
        if ($round === false) {
          return false;
        }
        $name = $round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
        foreach ($program as $programRound) {
          if (strpos($programRound->description, $name) !== false) {
            return true;
          }
        }
        return false;
    }

    private function isAdditionalRoundInProgram($roundId, $program)
    {
        $round = $this->tournamentHelper->getRound(intval($roundId));
        if ($round === false) {
          return false;
        }
        $name = $round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
        foreach ($program as $programRound) {
          if (strpos($programRound->description, $name) !== false && strpos($programRound->description, $round->matchType) !== false) {
            return true;
          }
        }
        return false;
    }

    private function ISO88592_2_WIN1250($tekst)
    {
      return strtr($tekst, "\xa1\xa6\xac\xb1\xb6\xbc", "\xa5\x8c\x8f\xb9\x9c\x9f");
    }

    private function getExecutionMarker($round): string
    {
        $floor = $round->floor ?? 'AB';
        $group = $round->executionGroup ?? null;
        $slot = $round->executionSlot ?? 1;
    
        if ($group !== null) {
            return ' {'.$floor.':'.$group.':'.$slot.'}';
        }
        if ($floor !== 'AB') {
            return ' {'.$floor.'}';
        }
        return '';
    }
    
    public function saveProgram($fileName, $Program, $type)
    {
        $tournamentDirectory = Cache::get('tournamentDirectory');
        $reportFile = @fopen(
            $tournamentDirectory.'/'.trim($fileName).'.csv', 'w'
        );
        if ($reportFile === false) {
          return false;
        }
        $layout = DB::table('layout')->first();

        $content = implode(';', [
          'Program_turnieju',
            $layout->startTime ?? '10:00:00',
            $layout->durationRound ?? 105,
            $layout->durationFinal ?? 110,
            $layout->parameter1 ?? '10',
            $layout->parameter2 ?? '15',
        ]);
        foreach ($Program as $round) {
            if ($type == 'old') {
                $content .= "\r\n".';9'.$round->roundName.' '.
                    $round->categoryName.' '.
                    $round->className.' '.
                    $round->styleName;
            } 
            else {
              $content .= "\r\n".';9'.$round->description;
            }
    
            // Tańce
            if ($round->isDance == 1) {
                $content .= ' (';
                if ($type === 'new') {
                  foreach (($round->dances ?? []) as $dance) {
                    $content .= ' '.$dance['dance'];
                  }
                } 
                else {
                  foreach (($round->dances ?? []) as $dance) {
                    $content .= ' '.$dance;
                  }
                }
                $content .= ' )';
            }

            $altDescription = $round->alternative_description
                ?? $round->alt_description
                ?? '';
    
            if (!empty($altDescription)) {
                $content .= '['.$altDescription.']';
            }
            $content .= $this->getExecutionMarker($round);
        }
        // Konwersja kodowania
        $content = mb_convert_encoding($content, 'ISO-8859-2');
        $content = $this->ISO88592_2_WIN1250($content);
    
        $length = strlen($content);
        $written = fwrite($reportFile, $content, $length);
    
        fclose($reportFile);
        if ($written === false || $written != $length) {
          return false;
        }
        return true;
    }

    public function saveCurrentProgram()
    {
        $compressedProgram = $this->getCompressedProgram();
        $fileName = request()->input('fileName');
        if ($this->saveProgram($fileName, $compressedProgram, 'new') == false) {
            Session::flash('status', 'error');
        } else {
            Session::flash('status', 'success');
        }

        return redirect('admin/program');
    }


    public function updateStartTime(Request $request)
    {
        $startTime = $request->validate([
            'stTime' => ['required', 'date_format:H:i'],
        ])['stTime'];
    
        DB::update('UPDATE layout SET startTime = ?', [$startTime]);
    
        return redirect()->route('admin.program.index');
    }

    public function showProgram()
    {
        $program = Round::orderBy('id')->get();
    
        $allAdditionalRounds = $this->tournamentHelper->getAdditionalRounds();
        $additionalRounds = [];
    
        $compressedProgram = $this->getCompressedProgram();
        $programItems = $this->getProgramItems($compressedProgram);
    
        $layout = Layout::first();
    
        $times = [];
        $itemTimes = [];
        $presentationTimes = [];
    
        // Ustalenie czasu rozpoczęcia
        if ($program->isNotEmpty() && $program[0]->closed == '1') {
    
            $definedTime = Carbon::now('Europe/Warsaw');
    
        } else {
    
            $definedTime = Carbon::createFromFormat(
                'H:i',
                substr($layout->startTime, 0, 5),
                'Europe/Warsaw'
            )->addMinutes((int) $layout->parameter1);
        }
    
        // Aktualne wykonanie muzyczne
        $currentPresentationId = $program
            ->where('closed', 0)
            ->where('isDance', 1)
            ->whereNotNull('presentationId')
            ->min('presentationId');
    
        // Dane dotyczące rund i uczestników
        $baseRounds = $this->tournamentHelper->getBaseRounds();
        $previousRounds = [];
    
        foreach ($programItems as $itemIndex => $item) {
    
            $lp = $itemIndex + 1;
    
            foreach ($item['rounds'] as $index => $programRound) {
    
                $src = $programRound->description;
                $srcUpper = mb_strtoupper($src, 'UTF-8');
    
                $couples = false;
                $votesRequired = null;
                $round = false;
                $categoryKey = null;
    
                // Rozpoznanie przerwy lub pokazu
                $bBreak =
                    mb_strpos($srcUpper, 'PRZERWA') !== false ||
                    mb_strpos($srcUpper, 'ROZDANIE') !== false ||
                    mb_strpos($srcUpper, 'ROZPOCZĘCIE') !== false ||
                    mb_strpos($srcUpper, 'ZAKOŃCZENIE') !== false ||
                    mb_strpos($srcUpper, 'OGŁOSZENIE') !== false ||
                    mb_strpos($srcUpper, 'WYNIKI') !== false ||
                    str_starts_with($srcUpper, 'POKAZ');
    
                if (!$bBreak) {
    
                    // Runda pokazowa
                    if (($pos = mb_strpos($srcUpper, 'POKAZOWA')) !== false) {
    
                        $suffix = mb_substr(
                            $src,
                            $pos + 8,
                            null,
                            'UTF-8'
                        );
    
                        $src = 'Wstępna'.$suffix;
    
                        $round = $this->tournamentHelper->getRound($src);
    
                        if (!$round) {
                            $round = $this->tournamentHelper->getRound(
                                'Finał'.$suffix
                            );
                        }
    
                    } else {
    
                        $round = $this->tournamentHelper->getRound($src);
                    }
    
                    $srcUpper = mb_strtoupper($src, 'UTF-8');
    
                    $roundType = preg_match('/^\s*1\/(\d+)/', $src, $matches)
                        ? (int) $matches[1]
                        : 0;
    
                    // Runda istnieje
                    if ($round) {
                      $couples = $round->NumberOfCouples ?: false;
                      if( empty($round->isFinal) &&
                            mb_stripos($programRound->description, 'POKAZOWA', 0, 'UTF-8') === false &&
                            (int) ($round->votesRequired ?? 0) > 0  ) {
                            $votesRequired = (int) $round->votesRequired;
                      }
                    }
                    else {
                      $couples = -1000;
                    }
                    
                    foreach ($baseRounds ?: [] as $baseRound) {
    
                        $descBase = mb_strtoupper(
                            $baseRound->categoryName.' '.
                            $baseRound->className.' '.
                            $baseRound->styleName,
                            'UTF-8'
                        );
    
                        // Pomijamy inne kategorie
                        if (mb_strpos($srcUpper, $descBase) === false) {
                            continue;
                        }
    
                        $categoryKey = $descBase;
    
                        // Kombinacja - wspólny klucz dla ST i LA
                        if (mb_strpos($categoryKey, 'KOMBINACJA') !== false) {
    
                            $categoryKey = preg_replace(
                                '/\s+(ST(D)?|LA(T)?)\s*$/u',
                                '',
                                $categoryKey
                            );
                        }
    
                        // Sprawdzamy rundę bazową,
                        // jeżeli bieżąca jeszcze nie istnieje
                        if (!$round) {
    
                            $desc = mb_strtoupper(
                                $baseRound->roundName.' '.$descBase,
                                'UTF-8'
                            );
    
                            $roundBase = preg_match(
                                '/^\s*1\/(\d+)/',
                                $desc,
                                $matches
                            ) ? (int) $matches[1] : 0;
    
                            // Runda identyczna z bazową
                            if (mb_strpos($srcUpper, $desc) !== false) {
    
                                $couples = $baseRound->closeRegistration != 'T'
                                    ? -$baseRound->baseNumberOfCouples
                                    : false;
    
                            // Runda wcześniejsza niż bazowa
                            } elseif ($roundType > $roundBase) {
    
                                $couples = -1000;
    
                            // Runda późniejsza - odwołanie do poprzedniego LP
                            } else {
    
                                $couples = false;
    
                                foreach (
                                    $previousRounds[$categoryKey] ?? []
                                    as $type => $point
                                ) {
                                    if ($type > $roundType) {
                                        $couples = -1000 - $point;
                                    }
                                }
                            }
                        }
    
                        break;
                    }
    
                    // Zapamiętanie rundy dla kolejnych punktów programu
                    if ($categoryKey !== null && $couples !== -1000) {
    
                        $previousRounds[$categoryKey][$roundType] = $lp;
                    }
                }
    
                // Dane pomocnicze dla widoku i obliczania czasu
                $programRound->couples = $couples;
                $programRound->votesRequired = $votesRequired;
                $programRound->lp = $lp;
                $programRound->isBreak = $bBreak;
    
                $compressedProgram[$index] = $programRound;
            }
        }
    
        // ==========================================================
        // OBLICZANIE CZASU PROGRAMU
        // ==========================================================
    
        $totalDuration = 0;
    
        foreach ($programItems as $itemIndex => $item) {
    
            $presentations = [];
            $roundPresentationKeys = [];
    
            // Zebranie wszystkich wykonań muzycznych danego punktu
            foreach ($item['rounds'] as $index => $programRound) {
    
                $roundPresentationKeys[$index] = [];
    
                foreach ($programRound->dances as $dance) {
    
                    // Zakończone tańce nie wpływają na pozostały czas
                    if ($dance['closed'] != '0') {
                        continue;
                    }
    
                    $presentationId = $dance['presentationId'] ?? null;
    
                    // Dla starszych rekordów bez presentationId
                    // używamy indywidualnego danceId
                    $presentationKey = $presentationId !== null
                        ? 'P_'.$presentationId
                        : 'D_'.$dance['danceId'];
    
                    // Obliczenie czasu wykonania
                    if ($programRound->isBreak) {
    
                        $minutes = !empty($dance['dance'])
                            ? (int) $dance['dance']
                            : 10;
    
                        $seconds = $minutes * 60;
    
                    } else {
    
                        $duration = $programRound->isFinal
                            ? (int) $layout->durationFinal
                            : (int) $layout->durationRound;
    
                        $groups = (int) (
                            $dance['groups'] ?? $programRound->groups
                        );
    
                        $seconds = $duration * $groups;
                    }
    
                    if (!isset($presentations[$presentationKey])) {
    
                        $presentations[$presentationKey] = [
                            'presentationId' => $presentationId,
                            'danceId'        => $dance['danceId'],
                            'seconds'        => $seconds,
                        ];
    
                    } else {
    
                        // Kategorie tańczące równocześnie:
                        // czas liczymy tylko raz
                        $presentations[$presentationKey]['seconds'] = max(
                            $presentations[$presentationKey]['seconds'],
                            $seconds
                        );
                    }
    
                    $roundPresentationKeys[$index][] = $presentationKey;
    
                    // Dla przerwy wystarczy jeden rekord
                    if ($programRound->isBreak) {
                        break;
                    }
                }
            }
    
            // Kolejność rzeczywistych wykonań muzycznych
            uasort($presentations, function ($a, $b) {
    
                if (
                    $a['presentationId'] !== null &&
                    $b['presentationId'] !== null
                ) {
                    return $a['presentationId'] <=> $b['presentationId'];
                }
    
                if ($a['presentationId'] !== null) {
                    return -1;
                }
    
                if ($b['presentationId'] !== null) {
                    return 1;
                }
    
                return $a['danceId'] <=> $b['danceId'];
            });
    
            // Czas rozpoczęcia całego punktu programu
            $itemTimes[$itemIndex] = !empty($presentations)
                ? $definedTime->format('H:i')
                : '';
    
            $itemDuration = 0;
            $itemPresentationTimes = [];
    
            // Naliczanie czasu każdego wykonania tylko raz
            foreach ($presentations as $key => $presentation) {
    
                $time = $definedTime->format('H:i');
    
                $itemPresentationTimes[$key] = $time;
                $presentationTimes[$key] = $time;
    
                $seconds = $presentation['seconds'];
    
                $definedTime->addSeconds($seconds);
    
                $itemDuration += $seconds;
            }
    
            // Czasy rozpoczęcia poszczególnych kategorii
            // Zachowujemy kompatybilność z dotychczasowym $times
            foreach ($item['rounds'] as $index => $programRound) {
    
                $times[$index] = '';
    
                foreach ($presentations as $key => $presentation) {
    
                    if (in_array(
                        $key,
                        $roundPresentationKeys[$index],
                        true
                    )) {
    
                        $times[$index] = $itemPresentationTimes[$key];
    
                        break;
                    }
                }
            }
    
            // Dodatkowe informacje o punkcie programu
            $programItems[$itemIndex]['time'] = $itemTimes[$itemIndex];
            $programItems[$itemIndex]['duration'] = $itemDuration;
            $programItems[$itemIndex]['presentationCount'] = count(
                $presentations
            );
    
            $totalDuration += $itemDuration;
        }
    
        // Zakończenie turnieju
        $endTime = '';
    
        if (!empty($compressedProgram)) {
    
            $endTime = $definedTime
                ->addMinutes((int) $layout->parameter2)
                ->format('H:i');
    
            // Kompatybilność ze starym widokiem
            $times[count($compressedProgram)] = $endTime;
    
            // Zakończenie według nowych punktów programu
            $itemTimes[count($programItems)] = $endTime;
        }
    
        ksort($times);
    
        // ==========================================================
        // RUNDY DODATKOWE
        // ==========================================================
    
        foreach ($allAdditionalRounds ?: [] as $round) {
    
            if (
                $this->isBasicRoundInProgram(
                    $round->roundId,
                    $compressedProgram
                ) &&
                !$this->isAdditionalRoundInProgram(
                    $round->roundId,
                    $compressedProgram
                )
            ) {
                $additionalRounds[] = $round;
            }
        }
    
        // ==========================================================
        // NUMERY BLOKÓW
        // ==========================================================
    
        $scheduleParts = $this->tournamentHelper->getPartsCSV();
    
        $PartsNo = [];
    
        foreach ($compressedProgram as $round) {
            foreach ($scheduleParts ?: [] as $category) {
                if (
                    mb_strpos(
                        mb_strtoupper($round->description, 'UTF-8'),
                        mb_strtoupper($category->name, 'UTF-8')
                    ) !== false
                ) {
                    if (!in_array($category->part, $PartsNo)) {
                        $PartsNo[] = $category->part;
                    }
                }
            }
        }
    
        $PartsStr = 'BLOK - '.implode(', ', $PartsNo);
    
        // ==========================================================
        // LISTA KATEGORII I RUND
        // ==========================================================
    
        $rounds = $baseRounds;
    
        $categoriesName = [];
        $roundNames = [];
        $additionalNames = [];
    
        if ($rounds) {
          $musicProgram = $this->getMusicProgram($programItems);
            foreach ($rounds as $round) {
    
                $description =
                    $round->categoryName.' '.
                    $round->className.' '.
                    $round->styleName.' ( ';
    
                foreach ($round->dances as $dance) {
    
                    $description .= $dance.' ';
                }
    
                $description .= ')';
    
                $categoriesName[] = $description;
            }
    
            $categoriesName = array_unique($categoriesName);
    
            asort($categoriesName);
    
            $categoriesNames = array_combine(
                $categoriesName,
                $categoriesName
            );
    
            $roundNames['1/32 Finału'] = '1/32 Finału';
            $roundNames['1/16 Finału'] = '1/16 Finału';
            $roundNames['1/8 Finału'] = '1/8 Finału';
            $roundNames['1/4 Finału'] = '1/4 Finału';
            $roundNames['1/2 Finału'] = '1/2 Finału';
            $roundNames['Finał'] = 'Finał';
            $roundNames['Runda Pokazowa'] = 'Runda Pokazowa';
            $roundNames['sh_br'] = 'Pokaz/Przerwa';
    
            $additionalNames[' '] = ' ';
            $additionalNames['Dodatkowa'] = 'Dodatkowa';
            $additionalNames['Baraż'] = 'Baraż';
    
        } else {
    
            return view('admin.tournamentChooser');
        }
    
        // ==========================================================
        // WIDOK
        // ==========================================================
    
        return view('admin.program')
            ->with('program', $program)
            ->with('compressedProgram', $compressedProgram)
            ->with('programItems', $programItems)
            ->with('additionalRounds', collect($additionalRounds))
            ->with('roundNames', $roundNames)
            ->with('categoriesNames', $categoriesNames)
            ->with('additNames', $additionalNames)
            ->with('layout', $layout)
            ->with('times', $times)
            ->with('itemTimes', $itemTimes)
            ->with('presentationTimes', $presentationTimes)
            ->with('currentPresentationId', $currentPresentationId)
            ->with('totalDuration', $totalDuration)
            ->with('endTime', $endTime)
            ->with('parts', $PartsStr)
            ->with('musicProgram', $musicProgram);
    }

    public function newProgram()
    {
        $baseRounds = $this->tournamentHelper->getBaseRounds();
        $tournamentDirectory = Cache::get('tournamentDirectory');

        $scheduleParts = $this->tournamentHelper->getPartsCSV();
  
        foreach ($baseRounds as $round) {
            $round->idx = 0;
            foreach ($scheduleParts as $index => $category) {
                if (mb_strpos(mb_strtoupper($round->className, 'UTF-8'), 'H.') !== false) {
                    $round->className = 'H';
                }
                $name = $round->categoryName.' '.$round->className.' '.$round->styleName;
                if (mb_strpos(mb_strtoupper($name, 'UTF-8'), mb_strtoupper($category->name, 'UTF-8')) !== false) {
                    $round->positionW = $category->part;
                    $round->idx = $index;
                }
            }
            if (! $round->positionW) { // undefined link to O block
                $round->positionW = '0';
            }
        }
        if ($scheduleParts) {
            usort($baseRounds, function ($a, $b): int {
                return ($a->positionW <=> $b->positionW)
                ?: ($a->idx <=> $b->idx);
            });
        }

        return view('admin.newProgram')
            ->with('tournamentDirectory', $tournamentDirectory)
            ->with('baseRounds', $baseRounds);
    }

    public function selectedCategories($type = 0)
    {
      //echo "<script> console.log('selectedCategories- type=".json_encode($type)."');</script>";
      // $var = json_encode($round,JSON_UNESCAPED_UNICODE);
      // echo "<script> console.log({$var})</script>";

      $stDancesTable = Config::get('ptt.stdDances');
      $rounds = $this->tournamentHelper->getBaseRounds();
      $classOneRoundOnly = Config::get('ptt.classOneRoundOnly');
      $bg_colors = ['#F1C40F', '#58D68D', '#DC7633', '#AED6F1', '#F0B27A', '#5DADE2', '#ccff66', '#ff33bb', '#E8DAEF', '#cc6699',
          '#EC7063', '#A569BD', '#1affff', '#ffff1a', '#D2B4DE', '#e60073', '#FEF5E7', '#1affa3', '#ff6600', '#1ac6ff'];

      if( $rounds ) {
        $categoriesName = [];
        $roundNames = [];
        $additionalNames = [];
        foreach ($rounds as $round) {
            if (! in_array($round->categoryName.' '.$round->className.' '.$round->styleName, $categoriesName, true)) {
                $description = $round->categoryName.' '.$round->className.' '.$round->styleName.' ( ';
                for ($i = 0; $i < count($round->dances); $i++) {
                    $description = $description.$round->dances[$i].' ';
                }
                $description = $description.')';
                $categoriesName[] = $description;
            }
        }
        $categoriesName = array_unique($categoriesName);
        asort($categoriesName);
        $categoriesNames = array_combine($categoriesName, $categoriesName);

        $roundNames['1/32 Finału'] = '1/32 Finału';
        $roundNames['1/16 Finału'] = '1/16 Finału';
        $roundNames['1/8 Finału'] = '1/8 Finału';
        $roundNames['1/4 Finału'] = '1/4 Finału';
        $roundNames['1/2 Finału'] = '1/2 Finału';
        $roundNames['Finał'] = 'Finał';
        $roundNames['Wstępna'] = 'Wstępna';
        $roundNames['Runda Pokazowa'] = 'Runda Pokazowa';
        $roundNames['Runda I'] = 'Runda I';

        $additionalNames[' '] = ' ';
        $additionalNames['Dodatkowa'] = 'Dodatkowa';
        $additionalNames['Baraż'] = 'Baraż';
      } 
      else {
        return redirect('admin/program');
      }
      if( empty( $type ) ) {
        $roundSelect = request()->input('selected');
        if (count((array)$roundSelect) == 0) { // empty
          return redirect('admin/program');
        }
        $Program = [];
        $count = -1;
        foreach ($roundSelect as $index) {
          $count++;
          if ($count > 19) {
              $count = 0;
          }
          $round = $this->tournamentHelper->getBaseRound(intval($index));
          $name = $round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
          $round->description = '[ '.$round->baseNumberOfCouples.' ] '.$name;
          $round->isDance = '1'; // always is dance :)
          $round->bg_color = $bg_colors[$count%20];
          if (mb_strpos(mb_strtoupper(trim($round->styleName), 'UTF-8'), 'KOMBINACJA') !== false &&
            mb_strpos(mb_strtoupper(trim($round->roundName), 'UTF-8'), 'WSTĘPNA') !== false) { // found Wstępna, add Runda Pokazowa
            if (count($round->dances) > 3) { // no make sence divide 3 dances
              $new_round_la = clone $round;
              $dances_st = [];
              $dances_lt = [];
              for ($i = 0; $i < count($round->dances); $i++) {
                if (in_array(mb_strtoupper($round->dances[$i], 'UTF-8'), $stDancesTable)) {// standard dance
                  $dances_st[] = $round->dances[$i];
                } 
                else {
                  $dances_lt[] = $round->dances[$i]; 
                }
              }
              $round->dances = $dances_st;
              $new_round_la->dances = $dances_lt;
              $name_st = $round->styleName.' ST';
              $name_lt = $round->styleName.' LA';
              $round->styleName = $name_st;
              $new_round_la->styleName = $name_lt;
              $round->description = '[ '.$round->baseNumberOfCouples.' ] '.$round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
              $new_round_la->description = '[ '.$round->baseNumberOfCouples.' ] '.$round->roundName.' '.$round->categoryName.' '.$round->className.' '.$new_round_la->styleName;

              $new_round_st_next = clone $round;
              $new_round_la_next = clone $new_round_la;
              $new_round_st_next->roundName = $new_round_la_next->roundName = 'Runda Pokazowa';
              $new_round_st_next->description = '[ '.$round->baseNumberOfCouples.' ] '.'Runda Pokazowa'.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
              $new_round_la_next->description = '[ '.$round->baseNumberOfCouples.' ] '.'Runda Pokazowa'.' '.$round->categoryName.' '.$round->className.' '.$new_round_la->styleName;
              $Program[] = $new_round_st_next;
              $Program[] = $new_round_la_next;
              $Program[] = $round;
              $Program[] = $new_round_la;
            } 
            else {
              $new_round = clone $round;
              $new_round->roundName = 'Runda Pokazowa';
              $new_round->description = '[ '.$round->baseNumberOfCouples.' ] '.$new_round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
              $Program[] = $new_round;
              $Program[] = $round;
            }
          } 
          elseif (mb_strpos(mb_strtoupper(trim($round->styleName), 'UTF-8'), 'KOMBINACJA') !== false) { // found kombination, divide to STD and LAT
            if (count($round->dances) > 3) { // more than 3 dances
              $new_round_la = clone $round;
              $dances_st = [];
              $dances_lt = [];
              for ($i = 0; $i < count($round->dances); $i++) {
                if (in_array(mb_strtoupper($round->dances[$i], 'UTF-8'), $stDancesTable)) {// standard dance
                  $dances_st[] = $round->dances[$i];
                } 
                else {
                  $dances_lt[] = $round->dances[$i];
                }
              }
              $round->dances = $dances_st;
              $new_round_la->dances = $dances_lt;
              $name_st = $round->styleName.' ST';
              $name_lt = $round->styleName.' LA';
              $round->styleName = $name_st;
              $new_round_la->styleName = $name_lt;
              $round->description = '[ '.$round->baseNumberOfCouples.' ] '.$round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
              $new_round_la->description = '[ '.$round->baseNumberOfCouples.' ] '.$round->roundName.' '.$round->categoryName.' '.$round->className.' '.$new_round_la->styleName;
              $Program[] = $round;
              $Program[] = $new_round_la;
            } 
            else {
                $Program[] = $round;
            }
          } 
          elseif (mb_strpos(mb_strtoupper(trim($round->roundName), 'UTF-8'), 'WSTĘPNA') !== false) { // found Wstępna, add Runda Pokazowa
              $new_round = clone $round;
              $new_round->roundName = 'Runda Pokazowa';
              $new_round->description = '[ '.$round->baseNumberOfCouples.' ] '.$new_round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
              $Program[] = $new_round;
              $Program[] = $round;
          } 
          else {
              $Program[] = $round;
          }
        }
        $ProgramCombination = [];
        $both = false;
        foreach ($Program as $index => $round) {
          if ($both) {
            unset($Program[$index]);
            $both = false;
            continue;
          }
          // Odczyt numeru rundy, niezależnie od liczby cyfr
          if( !preg_match('/^\s*1\/(\d+)/u', $round->roundName, $matches)
              || in_array( mb_strtoupper($round->className, 'UTF-8'), $classOneRoundOnly )
          ) {
            continue;
          }
          $round_no = (int) $matches[1];
          // Numer rundy musi być potęgą liczby 2 i większy od 1
          if ($round_no < 2 || ($round_no & ($round_no - 1)) !== 0) {
            \Log::warning('Nieprawidłowy numer rundy', [
                'roundName' => $round->roundName,
                'description' => $round->description,
                'round_no' => $round_no
            ]);
            continue;
          }
          $both = mb_stripos( trim($round->styleName), 'KOMBINACJA', 0, 'UTF-8' ) !== false;
          if ($both && !isset($Program[$index + 1])) {
              \Log::warning('Brak drugiej rundy kombinacji', [ 'description' => $round->description ]);
              $both = false;
              continue;
          }

          $round_copy = clone $round;
          if ($both) {
            $round_copy2 = clone $Program[$index + 1];
          }

          unset($Program[$index]);
          $ProgramCombination[] = $round_copy;
          if ($both) {
            $ProgramCombination[] = $round_copy2;
          }
        
          // Generowanie kolejnych rund aż do finału
          while ($round_no > 1) {
            $round_no = intdiv($round_no, 2);
            $roundName = $round_no == 1 ? 'Finał' : '1/'.$round_no.' Finału';
            $new_round = clone $round_copy;
            $new_round->roundName = $roundName;
            $new_round->description =
                $roundName.' '.
                $round_copy->categoryName.' '.
                $round_copy->className.' '.
                $round_copy->styleName;
        
            $ProgramCombination[] = $new_round;
            if ($both) {
              $new_round2 = clone $round_copy2;
              $new_round2->roundName = $roundName;
              $new_round2->description =
                  $roundName.' '.
                  $round_copy2->categoryName.' '.
                  $round_copy2->className.' '.
                  $round_copy2->styleName;
        
              $ProgramCombination[] = $new_round2;
            }
          }
        }
        // divide to two arrays - wstepna/pokazowa and rest
        $ProgramFinal = [];
        // $Program_LA = [];
        $ProgramPremilinary = [];
        foreach ($Program as $index => $point) {
          if (mb_strpos(mb_strtoupper($point->roundName), 'WSTĘPNA') !== false || mb_strpos(mb_strtoupper($point->roundName), 'POKAZ') !== false) {
            $ProgramPremilinary[] = $point;
            unset($Program[$index]);
          }
          else {
            $ProgramFinal[] = $point;
          }
        }
        usort($ProgramFinal, fn ($a, $b): int =>
            ($a->className <=> $b->className)
            ?: ($b->categoryName <=> $a->categoryName)
        );
        unset($Program);
        /* $Program = array_merge($ProgramPremilinary, $ProgramCombination);
        $Program = array_merge($Program, $ProgramFinal);
        $data = array_values($Program);
        $Program = array_combine(array_keys($data), $data); */
        $Program = array_merge( $ProgramPremilinary, $ProgramCombination, $ProgramFinal );
      } 
      else {// another operation
        $program = Session::get('new_program');
        if ($type == 'saveFile') { // save file
          $roundsIds = request()->input('roundId');
          $Program = [];
          foreach ($roundsIds as $id) {
            $Program[] = $program[$id];
          }
          $fileName = request()->input('fileName');
          if ($this->saveProgram($fileName, $Program, 'old') == false) {
              Session::flash('status', 'error');
          } else {
              Session::flash('status', 'success');
          }
          return redirect('admin/program');
        } 
        else {
          $program = Session::get('new_program');
          if ($type != 'nothing') {
            $roundsIds = request()->input('roundId');
            $Program = [];
            foreach ($roundsIds as $id) {
                $Program[] = $program[$id];
            }
          } 
          else {
            $Program = $program;
          }
        }
      }
      Session::put('new_program', $Program);

      return view('admin.programSet')
          ->with('program', $Program)
          ->with('roundNames', $roundNames)
          ->with('categoriesNames', $categoriesNames)
          ->with('additNames', $additionalNames);
    }

    public function postSelectedCategories($type = 0)
    {
      $added_all = [];
      if (empty($type)) {
          return redirect('admin/selectedCategories/nothing');
      } 
      else {// add round, break, show etc...
        $Program = Session::get('new_program');
        if ($type == 'addRound') {
          $roundName = request()->input('round');
          $category = request()->input('category');
          $additional = request()->input('additional');
          $added = clone reset($Program);
          $added->bg_color = '#7FFF00';
          if ((($pos = mb_strpos($category, '(')) !== false)) { // found dances
            $added->description = $roundName.' '.trim(substr($category, 0, $pos));
            foreach ($Program as $round) {
              if (mb_strpos($round->description, $added->description, 0, 'UTF-8') !== false &&
                  mb_strpos($round->description, $additional, 0, 'UTF-8') !== false) {
                return redirect('admin/program/selectedCategories/nothing');
              }
            }
            $added->roundName = $roundName;
            $dancesString = trim(substr($category, $pos), ' ()');
            $dances = $dancesString === '' ? [] : explode(' ', $dancesString);
            if (count($dances) > 0) {
              $cnt = count($dances);
              unset($added->dances);
              $added->dances = [];
              for ($i = 0; $i < $cnt; $i++) {
                $added->dances[] = strlen($dances[$i]) < 4 ? $dances[$i] : substr($dances[$i], 0, 3);
              }
            }
          }
          if (mb_strpos(mb_strtoupper(trim($added->description), 'UTF-8'), 'KOMBINACJA') !== false) { // found kombination, divide to STD and LAT
            if (count($added->dances) % 2 === 0) { // event number but odd don't divide:)
              $new_round_la = clone $added;
              $dances_st = [];
              $dances_lt = [];
              for ($i = 0; $i < count($added->dances) / 2; $i++) {
                $dances_st[] = $added->dances[$i];
                $dances_lt[] = $added->dances[$i + count($added->dances) / 2];
              }
              $added->dances = $dances_st;
              $new_round_la->dances = $dances_lt;
              $added->description = $added->description.' ST';
              $new_round_la->description = $new_round_la->description.' LA';
              if ($additional != ' ') {
                $new_round_la->matchType = $additional;
                $new_round_la->description = $new_round_la->description.' '.$additional;
                $new_round_la->isAdditional = true;
              }
              $added_all[] = $new_round_la;
            }
          }
          if ($additional != ' ') {
            $added->matchType = $additional;
            $added->description = $added->description.' '.$additional;
            $added->isAdditional = true;
          }
          $added_all[] = $added;
        } 
        elseif ($type == 'addShow') {
          $showName = trim(request()->input('showName'));
          $showNameDance = trim(request()->input('showNameDance'));
          $added = clone reset($Program);
          $added->description = $showName;
          $added->roundName = $showName;
          $added->categoryName = $added->className = $added->styleName = $added->matchType = '';
          $added->isAdditional = false;
          $added->bg_color = '#00FFFF';
          foreach ($Program as $round) {
              if (mb_strpos($round->description, $added->description, 0, 'UTF-8') !== false) {
                  return redirect('admin/program/selectedCategories/nothing');
              }
          }
          if (! empty($showNameDance)) {
            $dances = explode(' ', $showNameDance);
            if( $dances[0] !== '' ) {
              $cnt = count($dances);
              unset($added->dances);
              $added->dances = [];
              for ($i = 0; $i < $cnt; $i++) {
                $added->dances[] = strlen($dances[$i]) < 4 ? $dances[$i] : substr($dances[$i], 0, 3);
              }
            } 
            else {
              unset($added->dances);
              $added->isDance = 0;
            }
          } else {
            unset($added->dances);
            $added->isDance = 0;
          }
          $added_all[] = $added;
        } 
        elseif ($type == 'addBreak') {
          $BreakName = request()->input('BreakName');
          $breakTime = request()->input('breakTime');
          $added = clone reset($Program);
          $added->description = $BreakName;
          $added->roundName = $BreakName;
          $added->categoryName = $added->className = $added->styleName = $added->matchType = '';
          $added->isAdditional = false;
          $added->bg_color = '#FFFF00';
          foreach ($Program as $round) {
            if (mb_strpos($round->description, $added->description, 0, 'UTF-8') !== false) {
              return redirect('admin/program/selectedCategories/nothing');
            }
          }
          if (! empty($breakTime)) {
            unset($added->dances);
            $added->dances = [];
            $added->dances[] = $breakTime;
          } else {
            unset($added->dances);
            $added->isDance = 0;
          }
          $added_all[] = $added;
        }
      }
      if (empty($added_all) == false) {
        foreach ($added_all as $point) {
          array_push($Program, $point);
        }
      }
      return view('admin.programTemp')
              ->with('program', $Program)
              ->with('cmd', true);
    }

    public function editProgram($cmd = 0)
    {
      $additionalRounds = null;
      $layout = Layout::get();

      if ($cmd) {
        $program = Session::get('new_program');
      } else {
        $program = $this->getCompressedProgram();
        
        $baseRounds = $this->tournamentHelper->getBaseRounds();
        foreach ($program as $index => $programRound) {
          $src = $programRound->description;
          $srcUpper = mb_strtoupper($src, 'UTF-8');
          $couples = false;
          $round = false;
        
          // Check break or show
          $bBreak = mb_strpos($srcUpper, 'PRZERWA') !== false || str_starts_with($srcUpper, 'POKAZ');
          if (!$bBreak) {
            // Show round - check preliminary or final round
            if (($pos = mb_strpos($srcUpper, 'POKAZOWA')) !== false) {
              $suffix = mb_substr($src, $pos + 8, null, 'UTF-8');
              $src = 'Wstępna'.$suffix;
        
              $round = $this->tournamentHelper->getRound($src);
              if (!$round) {
                $round = $this->tournamentHelper->getRound('Finał'.$suffix);
              }
            } 
            else {
              $round = $this->tournamentHelper->getRound($src);
            }
        
            // Round already exists
            if ($round) {
                $couples = $round->NumberOfCouples ?: false;
            } 
            else {
              // Round or category does not exist by default
              $couples = -1000;
              $srcUpper = mb_strtoupper($src, 'UTF-8');
              $roundType = preg_match('/^\s*1\/(\d+)/', $src, $matches) ? (int)$matches[1] : 0;
              foreach ($baseRounds ?: [] as $baseRound) {
                $descBase = mb_strtoupper( $baseRound->categoryName.' '.$baseRound->className.' '.$baseRound->styleName, 'UTF-8' );
        
                // Skip other categories
                if (mb_strpos($srcUpper, $descBase) === false)
                  continue;
        
                $desc = mb_strtoupper($baseRound->roundName.' '.$descBase,'UTF-8' );
                $roundBase = preg_match('/^\s*1\/(\d+)/', $desc, $matches) ? (int)$matches[1] : 0;
                // Same round as base round
                if (mb_strpos($srcUpper, $desc) !== false) {
                    $couples = $baseRound->closeRegistration != 'T'
                        ? $baseRound->baseNumberOfCouples
                        : false;
                }
                // Earlier round than base round - not required
                elseif ($roundType > $roundBase) {
                    $couples = -1000;
                }
                // Later round than base round
                else {
                    $couples = false;
                }
                break;
              }
            }
          }
          $program[$index]->couples = $couples;
        }
      }

      return view('admin.programEdit')
          ->with('program', $program)
          ->with('action', $cmd)
          ->with('additionalRounds', $additionalRounds)
          ->with('layout', $layout[0]);
    }

    public function linkProgram()
    {
        $file = request()->file('program_add');
    
        if ($file === null) {
            return redirect('admin/program');
        }
    
        $parsedProgram = $this->getCompressedProgram();
        $programAdd = $this->tournamentHelper->parseScheduleFile($file);
    
        $maxId = (int) Round::max('id');
        $maxGroup = (int) Round::max('executionGroup');
    
        $programAddnew = [];
        $groupMap = [];
        $existingDescriptions = [];
    
        // Opisy istniejących rund
        foreach ($parsedProgram as $round) {
            $existingDescriptions[trim($round->description)] = true;
        }
    
        foreach ($programAdd ?? [] as $additional) {
    
            $description = trim($additional->description);
    
            // Pomijamy rundy już istniejące
            if (isset($existingDescriptions[$description])) {
                continue;
            }
    
            $additional->id = ++$maxId;
    
            // Parkiet
            $additional->floor = $additional->floor ?? 'AB';
    
            // Zestaw
            $additional->executionSlot = $additional->executionSlot ?? 1;
    
            // Nowy identyfikator grupy wykonania
            $oldGroup = (int) ($additional->executionGroup ?? 0);
    
            if ($oldGroup > 0) {
    
                if (!isset($groupMap[$oldGroup])) {
                    $groupMap[$oldGroup] = ++$maxGroup;
                }
    
                $additional->executionGroup = $groupMap[$oldGroup];
    
            } else {
    
                $additional->executionGroup = null;
                $additional->executionSlot = 1;
            }
    
            $additional->presentationId = null;
    
            $programAddnew[] = $additional;
        }
    
        return view('admin.programAdd')
            ->with('program', $parsedProgram)
            ->with('programAdd', $programAddnew);
    }

    public function postAdditionalRound()
    {
        $all = Round::all();
        $maxId = 0;
        $layout = Layout::get();

        foreach ($all as $oneDance) {
            if ($oneDance->id > $maxId) {
                $maxId = $oneDance->id;
            }
        }
        $program = $this->getCompressedProgram();
        $additionalRounds = [];
        $additionalRoundId = request()->input('additionalRoundId');
        $round = $this->tournamentHelper->getRound(intval($additionalRoundId));
        $name = $round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
        foreach ($program as $programRound) {
            if (mb_strpos($programRound->description, $name, 0, 'UTF-8') === false) {
                continue;
            }
            if (mb_strpos($programRound->description, $round->matchType, 0, 'UTF-8') !== false) {
                continue;
            }
            if (mb_strpos($programRound->description, 'Dodatkowa', 0, 'UTF-8') !== false) {
                continue;
            }
            if (mb_strpos($programRound->description, 'Baraż', 0, 'UTF-8') !== false) {
                continue;
            }

            $newRound = clone $programRound;
            $newRound->description = $newRound->description.' '.$round->matchType;
            $newRound->id = $maxId + 1;
            $maxId = $maxId + 1;
            $exists = false;
            foreach ($program as $programRound2) {
                if (mb_strpos($programRound2->description, $name, 0, 'UTF-8') !== false
                   && mb_strpos($programRound2->description, $round->matchType, 0, 'UTF-8') !== false) {
                    $exists = true;
                    break;
                }
            }
            if ($exists == false) {
                $additionalRounds[] = $newRound;
            }
        }

        return view('admin.programEdit')
            ->with('program', $program)
            ->with('additionalRounds', $additionalRounds)
            ->with('layout', $layout[0]);
    }

    public function postAddedRound()
    {
        $all = Round::all();
        $maxId = 0;
        $layout = Layout::get();

        foreach ($all as $oneDance) {
            if ($oneDance->id > $maxId) {
                $maxId = $oneDance->id;
            }
        }
        $program = $this->getCompressedProgram();
        $additionalRounds = [];
        $roundName = request()->input('round');
        $category = request()->input('category');
        $additional = request()->input('additional');
        if ($roundName == 'my') {
            $roundName = request()->input('myround');
        }
        if ($roundName == 'sh_br') {
            $roundName = request()->input('mybreakshow_name');
            $category = '( '.request()->input('mybreakshow_dance').' )';
        }

        $added = clone reset($program);
        if ((($pos = mb_strpos($category, '(')) !== false)) { // found dances
            $added->description = $roundName.' '.trim(substr($category, 0, $pos));
            foreach ($program as $round) {
                if (mb_strpos($round->description, $added->description, 0, 'UTF-8') !== false &&
                    mb_strpos($round->description, $additional, 0, 'UTF-8') !== false) {
                    return redirect('admin/program');
                }
            }
            $added->roundName = $roundName;
            $added->alternative_description = '';
            $added->id = $maxId + 1;
            $added->groups = 1;
            $maxId = $maxId + 1;
            $dancesString = trim(substr($category, $pos), ' ()');
            $dances = $dancesString === '' ? [] : explode(' ', $dancesString);
            unset($added->dances);
            $temp_dances = [];

            if( count($dances) > 0 ) {
                $cnt = count($dances);
                $added->dance = $dances[0];
                for ($i = 0; $i < $cnt; $i++) {
                    $temp_dances[] = ['dance' => $dances[$i], 'closed' => '0', 'danceId' => $i + 1, 'order' => ''];
                }
                $added->dances = $temp_dances;
            }
        }
        if (mb_strpos(mb_strtoupper(trim($added->description), 'UTF-8'), 'KOMBINACJA') !== false) { // found kombination, divide to STD and LAT
            if (count($added->dances) % 2 === 0) { // event number but odd don't divide:)
                $new_round_la = clone $added;
                $dances_st = [];
                $dances_lt = [];
                for ($i = 0; $i < count($added->dances) / 2; $i++) {
                    $dances_st[] = $added->dances[$i];
                    $dances_lt[] = $added->dances[$i + count($added->dances) / 2];
                }
                $added->groups = 1;
                $added->dances = $dances_st;
                $new_round_la->dances = $dances_lt;
                $added->description = $added->description.' ST';
                $new_round_la->description = $new_round_la->description.' LA';
                $new_round_la->id = $maxId + 1;
                if ($additional != ' ') {
                    $new_round_la->matchType = $additional;
                    $new_round_la->description = $new_round_la->description.' '.$additional;
                    $new_round_la->isAdditional = true;
                }
                $additionalRounds[] = $new_round_la;
            }
        }
        if ($additional != ' ') {
            $added->matchType = $additional;
            $added->description = $added->description.' '.$additional;
            $added->isAdditional = true;
        }
        $additionalRounds[] = $added;

        return view('admin.programEdit')
            ->with('program', $program)
            ->with('additionalRounds', $additionalRounds)
            ->with('layout', $layout[0]);
    }

    public function saveParameters()
    {
        $layout = Layout::get();
        $program = $this->getCompressedProgram();

        /**$durationRound = request()->input('intDurationElm');
        $durationFinal = request()->input('intDurationFin');
        $parameter1 = request()->input('intDurationStart');
        $parameter2 = request()->input('intDurationEnd');

        if ($durationRound) {
            DB::update('update layout set durationRound = ?', [$durationRound]);
        }
        if ($durationFinal) {
            DB::update('update layout set durationFinal = ?', [$durationFinal]);
        }
        if ($parameter1) {
            DB::update('update layout set parameter1 = ?', [$parameter1]);
        }
        if ($parameter2) {
            DB::update('update layout set parameter2 = ?', [$parameter2]);
        }*/
        $fields = [
          'durationRound' => 'intDurationElm',
          'durationFinal' => 'intDurationFin',
          'parameter1'    => 'intDurationStart',
          'parameter2'    => 'intDurationEnd',
        ];
        
        foreach ($fields as $column => $input) {
          $value = request()->input($input);
        
          if ($value !== null && $value !== '') {
              DB::table('layout')->update([$column => $value]);
          }
        }

        return view('admin.programEdit')
          ->with('program', $program)
          ->with('additionalRounds', null)
          ->with('layout', $layout[0]);
    }

    public function postSelectProgram(Request $request)
    {
        if ($request->file('program') == null) {
            return redirect('admin/program');
        }
    
        $parsedProgram = $this->tournamentHelper
            ->parseScheduleFile($request->file('program'));
    
        // Aktualne parametry z bazy danych
        $layoutData = (array) DB::table('layout')->first();
    
        // Parametry odczytane z nagłówka CSV
        $csvLayout = $this->tournamentHelper->getScheduleLayout();
    
        // Parametry z CSV mają pierwszeństwo
        if (!empty($csvLayout)) {
            $layoutData = array_replace($layoutData, $csvLayout);
        }

        return view('admin.programTemp')
            ->with('program', $parsedProgram)
            ->with('layoutData', $layoutData)
            ->with('cmd', false);
    }
    
    private function getPresentationDanceOrder(array $rounds): array
    {
        $categories = [];
        $danceOrder = [];
        $edges = [];
        $inDegree = [];
    
        // Odtworzenie oryginalnej kolejności tańców w kategoriach
        foreach ($rounds as $round) {
            $dance = $round['dance'];
    
            $categories[$round['_roundIndex']][$round['_danceIndex']] = $dance;
    
            if (!array_key_exists($dance, $inDegree)) {
                $inDegree[$dance] = 0;
                $edges[$dance] = [];
            }
        }
    
        // Zależności pomiędzy kolejnymi tańcami
        foreach ($categories as $dances) {
            ksort($dances, SORT_NUMERIC);
    
            $previous = null;
    
            foreach ($dances as $dance) {
                if (
                    $previous !== null &&
                    $previous !== $dance &&
                    !isset($edges[$previous][$dance])
                ) {
                    $edges[$previous][$dance] = true;
                    $inDegree[$dance]++;
                }
    
                $previous = $dance;
            }
        }
    
        // Sortowanie z zachowaniem wszystkich zależności
        while (count($danceOrder) < count($inDegree)) {
            $found = false;
    
            foreach ($inDegree as $dance => $degree) {
                if ($degree !== 0 || isset($danceOrder[$dance])) {
                    continue;
                }
    
                $danceOrder[$dance] = count($danceOrder);
    
                foreach ($edges[$dance] as $nextDance => $value) {
                    $inDegree[$nextDance]--;
                }
    
                $found = true;
                break;
            }
    
            // Sprzeczna kolejność tańców w połączonych kategoriach
            if (!$found) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'program' => 'Sprzeczna kolejność tańców w połączonych kategoriach: '
                        . implode(', ', array_diff(
                            array_keys($inDegree),
                            array_keys($danceOrder)
                        )),
                ]);
            }
        }
    
        return $danceOrder;
    }
    
    private function prepareProgramPresentations(array $data): array
    {
        $items = [];
        $groupIndexes = [];
    
        // Grupowanie rekordów w punkty programu
        foreach ($data as $round) {
            $group = $round['executionGroup'];
    
            if ($group !== null) {
                if (!isset($groupIndexes[$group])) {
                    $groupIndexes[$group] = count($items);
    
                    $items[] = [
                        'group' => $group,
                        'rounds' => [],
                    ];
                }
    
                $items[$groupIndexes[$group]]['rounds'][] = $round;
            } else {
                $items[] = [
                    'group' => null,
                    'rounds' => [$round],
                ];
            }
            if ($i < count($roundsFromDB) - 1) {
              $nextRoundIdFromDB = $roundsFromDB[$i + 1]->id;
            }
            break;
          }
        }
    
        $prepared = [];
        $presentationId = 0;
    
        foreach ($items as $item) {
    
            // Zwykła runda
            if ($item['group'] === null) {
                $round = $item['rounds'][0];
                $round['presentationId'] = ++$presentationId;
                $prepared[] = $round;
                continue;
            }
    
            // Połączone rundy
            $rounds = $item['rounds'];
    
            // Kolejność uwzględniająca wszystkie kategorie
            $danceOrder = $this->getPresentationDanceOrder($rounds);
    
            // Domyślna kolejność wykonania:
            // taniec -> zestaw -> kolejność kategorii
            usort($rounds, function ($a, $b) use ($danceOrder) {
                return [
                    $danceOrder[$a['dance']],
                    $a['executionSlot'],
                    $a['_roundIndex'],
                ] <=> [
                    $danceOrder[$b['dance']],
                    $b['executionSlot'],
                    $b['_roundIndex'],
                ];
            });
    
            $previousKey = null;
    
            foreach ($rounds as $round) {
                $key = $round['dance'] . ':' . $round['executionSlot'];
    
                if ($key !== $previousKey) {
                    $presentationId++;
                    $previousKey = $key;
                }
    
                $round['presentationId'] = $presentationId;
                $prepared[] = $round;
            }
        }
    
        // Zebranie ręcznie ponumerowanych tańców
        $order = [];
    
        foreach ($prepared as $index => $round) {
            if ($round['_order'] !== null) {
                $order[$index] = $round['_order'];
            }
        }
    
        asort($order, SORT_NUMERIC);
    
        $final = [];
        $orderedIndexes = array_keys($order);
        $orderPosition = 0;
    
        foreach ($prepared as $index => $round) {
            if (array_key_exists($index, $order)) {
                $final[] = $prepared[$orderedIndexes[$orderPosition++]];
            } else {
                $final[] = $round;
            }
        }
    
        foreach ($final as &$round) {
            $round['danceOrder'] = $round['_order'];
    
            unset(
                $round['_roundIndex'],
                $round['_danceIndex'],
                $round['_order']
            );
        }
    
        unset($round);
    
        return $final;
    }    
    public function postFinalProgram()
    {
        $request = request();
    
        // Dotychczasowe dane formularza
        $roundsNames = (array) $request->input('roundName', []);
        $roundsAlternativeNames = $request->input('roundAlternativeName');
        $roundsIds = (array) $request->input('roundId', []);
        $roundIsDance = (array) $request->input('isDance', []);
        $groupsIds = $request->input('groupId');
    
        // Nowe dane dotyczące parkietów
        $floors = (array) $request->input('floor', []);
        $executionGroups = (array) $request->input('executionGroup', []);
        $executionSlots = (array) $request->input('executionSlot', []);
    
        // Parametry czasowe
        $layoutData = [];
    
        $startTime = $request->input('stTime');
        $durationRound = $request->input('intDurationElm');
        $durationFinal = $request->input('intDurationFin');
    
        if ($startTime !== null && $startTime !== '') {
            $layoutData['startTime'] = $startTime;
        }
    
        if ($durationRound !== null && $durationRound !== '') {
            $layoutData['durationRound'] = (int) $durationRound;
        }
    
        if ($durationFinal !== null && $durationFinal !== '') {
            $layoutData['durationFinal'] = (int) $durationFinal;
        }
    
        if ($request->has('parameter1')) {
            $layoutData['parameter1'] = $request->input('parameter1') !== ''
                ? $request->input('parameter1')
                : null;
        }
    
        if ($request->has('parameter2')) {
            $layoutData['parameter2'] = $request->input('parameter2') !== ''
                ? $request->input('parameter2')
                : null;
        }
    
        $data = [];
        $error = -1;
    
        $count = count($roundsIds);
    
        for ($i = 0; $i < $count; $i++) {
    
            $description = trim((string) ($roundsNames[$i] ?? ''));
    
            // Alternatywny opis
            $alt = null;
    
            if (is_array($roundsAlternativeNames)) {
                $alt = $roundsAlternativeNames[$i] ?? null;
            } elseif (is_string($roundsAlternativeNames)) {
                $alt = $roundsAlternativeNames;
            }
    
            if (is_array($alt)) {
                $alt = reset($alt);
            }
    
            $alt = trim((string) ($alt ?? ''));
    
            // Parkiet
            $floor = strtoupper((string) ($floors[$i] ?? 'AB'));
    
            if (!in_array($floor, ['A', 'B', 'AB'], true)) {
                $floor = 'AB';
            }
    
            // Grupa wykonania
            $executionGroup = $executionGroups[$i] ?? null;
    
            $executionGroup = (int) $executionGroup > 0
                ? (int) $executionGroup
                : null;
    
            // Zestaw
            $executionSlot = max(1, (int) ($executionSlots[$i] ?? 1));
    
            if ($executionGroup === null) {
                $executionSlot = 1;
            }
    
            $isDanceFlag = (string) ($roundIsDance[$i] ?? '0') === '1';
    
            $danceNames = (array) $request->input(
                $roundsIds[$i] . 'DanceName',
                []
            );
    
            // Wspólne dane dla wszystkich tańców danej rundy
            $baseRound = [
                'description'             => $description,
                'alternative_description' => $alt,
                'floor'                   => $floor,
                'executionGroup'          => $executionGroup,
                'executionSlot'           => $executionSlot,
                'presentationId'          => null,
            ];
    
            if ($isDanceFlag && !empty($danceNames)) {
    
                // Typ rundy
                if (mb_strpos($description, 'Dodatkowa', 0, 'UTF-8') !== false) {
                    $type = 'Dodatkowa';
                } elseif (mb_strpos($description, 'Baraż', 0, 'UTF-8') !== false) {
                    $type = 'Baraż';
                } else {
                    $type = null;
                }
    
                // Pobieramy rundę tylko raz, zamiast dla każdego tańca
                $roundData = false;
    
                $hasGroups = is_array($groupsIds)
                    && isset($groupsIds[$i])
                    && $groupsIds[$i] !== '';
    
                if (!$hasGroups) {
                    $roundData = $this->tournamentHelper->getRound(
                        $description
                    );
                }
    
                foreach ($danceNames as $danceIndex => $danceName) {
    
                    $danceName = (string) $danceName;
    
                    $round = $baseRound;
    
                    $round['isDance'] = 1;
                    $round['dance'] = $danceName;
                    $round['type'] = $type;
    
                    // Stan checkboxa
                    $closedInput = $request->input(
                        $roundsIds[$i] . $danceName
                    );
    
                    $round['closed'] = (int) filter_var(
                        $closedInput,
                        FILTER_VALIDATE_BOOLEAN
                    );
    
                    // Liczba grup
                    if ($hasGroups) {
    
                        $round['groups'] = (int) $groupsIds[$i];
    
                    } elseif ($roundData !== false) {
    
                        $dance = $this->tournamentHelper->getDanceCouples(
                            $roundData->roundId,
                            $danceName,
                            $error
                        );
    
                        $round['groups'] = $dance !== false
                            ? count($dance->couples)
                            : 1;
    
                    } else {
    
                        $round['groups'] = 1;
                    }
    
                    // Dotychczasowy ręczny order
                    $danceOrder = $request->input(
                        'order' . $roundsIds[$i] . $danceName
                    );
    
                    // Dane pomocnicze - nie zapisujemy ich do bazy
                    $round['_roundIndex'] = $i;
                    $round['_danceIndex'] = $danceIndex;
                    $round['_order'] = ($danceOrder === null || $danceOrder === '')
                        ? null
                        : (int) $danceOrder;
    
                    $data[] = $round;
                }
    
            } else {
    
                // Pozycja nietaneczna
                $round = $baseRound;
    
                $round['isDance'] = 0;
                $round['closed'] = 1;
                $round['dance'] = '';
                $round['type'] = null;
                $round['groups'] = 1;
    
                $round['floor'] = 'AB';
                $round['executionGroup'] = null;
                $round['executionSlot'] = 1;
    
                $round['_roundIndex'] = $i;
                $round['_danceIndex'] = 0;
                $round['_order'] = null;
    
                $data[] = $round;
            }
        }
    
        // Ustalenie kolejności i nadanie presentationId
        $final = $this->prepareProgramPresentations($data);
    /*dd(collect($final)->map(function ($round, $index) {
      return [
        'lp'             => $index + 1,
        'description'    => $round['description'],
        'dance'          => $round['dance'],
        'presentationId' => $round['presentationId'],
        ];
      })->all());*/
        // Zapis całego programu
        DB::transaction(function () use ($final, $layoutData) {
            $this->resetProgramInLocalDB();
            if (!empty($layoutData)) {
                DB::table('layout')->update($layoutData);
            }
    
            if (!empty($final)) {
                $columnsPerRow = count($final[0]);
                $maxBindings = 999;
                $chunkSize = max(
                    1,
                    min(100, (int) floor($maxBindings / $columnsPerRow))
                );
                foreach (array_chunk($final, $chunkSize) as $chunk) {
                    Round::insert($chunk);
                }
            }
        });
        return redirect('admin/program');
    }

    private function findPreviousConflictRound(string $description)
    {
        $description = trim($description);
    
        // Finał = 1, półfinał = 2, ćwierćfinał = 4 itd.
        if (preg_match('/^1\/(\d+)\s+Finału\s+(.+)$/iu', $description, $matches)) {
            $stage = (int) $matches[1];
            $category = trim($matches[2]);
        } elseif (preg_match('/^Finał\s+(.+)$/iu', $description, $matches)) {
            $stage = 1;
            $category = trim($matches[1]);
        } else {
            return false;
        }
    
        // Szukamy od najbliższej wcześniejszej rundy
        for ($previous = $stage * 2; $previous <= 1024; $previous *= 2) {
    
            $previousDescription = '1/'.$previous.' Finału '.$category;
    
            $round = $this->tournamentHelper->getRoundWithType(
                $previousDescription,
                ''
            );
    
            if ($round) {
                $couples = $this->getActualRoundCouples($round);
    
                if (!empty($couples)) {
                    return $round;
                }
            }
        }
    
        return false;
    }

    private function findConflictBaseRound(string $description)
    {
        // Usuwamy nazwę etapu rundy, pozostawiając kategorię,
        // klasę oraz styl taneczny.
        $category = preg_replace(
            '/^(?:1\/\d+\s+Finału|Finał(?:\s+[AB])?|Wstępna|Runda\s+Pokazowa)\s+/iu',
            '',
            trim($description)
        );
    
        $normalize = static fn($value) => mb_strtolower(
            preg_replace('/\s+/u', ' ', trim($value)),
            'UTF-8'
        );
    
        $category = $normalize($category);
    
        foreach ($this->tournamentHelper->getBaseRounds() as $baseRound) {
    
            $baseDescription = implode(' ', [
                $baseRound->categoryName,
                $baseRound->className,
                $baseRound->styleName,
            ]);
    
            if ($normalize($baseDescription) === $category) {
                return $baseRound;
            }
        }
    
        return false;
    }

    private function getConflictParticipants(string $description): array
    {
        $description = trim($description);
    
        // Runda pokazowa korzysta z danych rundy wstępnej
        $description = preg_replace(
            '/^Runda\s+Pokazowa\s+/iu',
            'Wstępna ',
            $description
        );
    
        // Kombinacja ST/LA – wspólne źródło uczestników
        if (preg_match('/\bKombinacja\b/iu', $description)) {
            $description = preg_replace(
                '/\s+(ST|LA)$/iu',
                '',
                $description
            );
        }
    
        $type = '';
    
        if (mb_stripos($description, 'Dodatkowa') !== false) {
            $type = 'Dodatkowa';
        } elseif (mb_stripos($description, 'Baraż') !== false) {
            $type = 'Baraż';
        }

    
        $couples = [];
        $potential = true;
        $baseRoundId = 0;
    
        // =====================================================
        // 1. Szukamy właściwej rundy w round.db
        // =====================================================
    
        $round = $this->tournamentHelper->getRoundWithType(
            $description,
            $type
        );
    
        if ($round) {
    
            $baseRoundId = (int) ($round->baseRoundId ?? 0);
    
            $couples = $this->getActualRoundCouples($round);
    
            if (!empty($couples)) {
                $potential = false;
            }
        }
    
        // =====================================================
        // 2. Runda istnieje, ale nie ma jeszcze uczestników.
        //    Szukamy najbliższej wcześniejszej obsadzonej rundy.
        // =====================================================
    
        if (empty($couples) && $round && $baseRoundId > 0) {
    
            $previousRounds = [];
    
            foreach ($this->tournamentHelper->getRounds() as $previous) {
    
                if ((int) $previous->baseRoundId !== $baseRoundId) {
                    continue;
                }
    
                if (!empty($previous->isAdditional)) {
                    continue;
                }
    
                if ($previous->roundSequence >= $round->roundSequence) {
                    continue;
                }
    
                $previousRounds[] = $previous;
            }
    
            usort(
                $previousRounds,
                fn($a, $b) => $b->roundSequence <=> $a->roundSequence
            );
    
            foreach ($previousRounds as $previous) {
    
                $couples = $this->getActualRoundCouples($previous);
    
                if (!empty($couples)) {
                    break;
                }
            }
        }
    
        // =====================================================
        // 3. Runda nie istnieje lub nie znaleziono uczestników.
        //    Szukamy wcześniejszej rundy na podstawie opisu.
        // =====================================================
    
        if (empty($couples)) {
    
            $previous = $this->findPreviousConflictRound($description);
    
            if ($previous) {
    
                $baseRoundId = (int) ($previous->baseRoundId ?? 0);
    
                $couples = $this->getActualRoundCouples($previous);
            }
        }
    
        // =====================================================
        // 4. Szukamy kategorii bazowej w struktura.db.
        //    Obsługa kategorii z otwartą rejestracją.
        // =====================================================
    
        if (empty($couples) && $baseRoundId <= 0) {
    
            $baseRound = $this->findConflictBaseRound($description);
    
            if ($baseRound) {
                $baseRoundId = (int) $baseRound->roundId;
            }
        }
    
        // =====================================================
        // 5. Pobieramy wszystkich zarejestrowanych uczestników
        //    kategorii bazowej.
        // =====================================================
    
        if (empty($couples) && $baseRoundId > 0) {
    
            $couples = $this->tournamentHelper->getCouples(
                $baseRoundId
            );
        }
    
        // =====================================================
        // 6. Budujemy listę zawodników według identyfikatorów.
        // =====================================================
    
        $participants = [];
    
        foreach ($couples as $couple) {
    
            foreach (['A', 'B'] as $side) {
    
                $id = trim((string) ($couple->{'plId'.$side} ?? ''));
    
                if ($id === '' || preg_match('/^0+$/', $id)) {
                    continue;
                }
    
                if (ctype_digit($id)) {
                    $id = ltrim($id, '0');
                }
    
                $participants[$id] = [
                    'id' => $id,
                    'number' => $couple->number,
                    'name' => trim(
                        ($couple->{'firstName'.$side} ?? '') . ' ' .
                        ($couple->{'lastName'.$side} ?? '')
                    ),
                ];
            }
        }
    
        return [
            'participants' => $participants,
            'potential' => $potential,
            'available' => !empty($participants),
        ];
    }
    private function getActualRoundCouples($round): array
    {
      if (!$round || empty($round->dances)) {
        return [];
      }
    
      $error = -1;
      $dance = $this->tournamentHelper->getDanceCouples(
          $round->roundId,
          $round->dances[0],
          $error
      );
    
      if (!$dance || empty($dance->couples)) {
          return [];
      }
      return $this->tournamentHelper->getCouplesInRound($round);
    }

    public function checkProgramConflicts()
    {
      $request = request();
    
      $names = (array) $request->input('roundName', []);
      $ids = (array) $request->input('roundId', []);
      $isDance = (array) $request->input('isDance', []);
      $floors = (array) $request->input('floor', []);
      $groups = (array) $request->input('executionGroup', []);
      $slots = (array) $request->input('executionSlot', []);
    
      $program = [];
      $conflicts = [];
      $unavailable = [];
      $cache = [];
    
      // Budowa aktualnego programu
      foreach ($ids as $i => $id) {
        $description = trim((string) ($names[$i] ?? ''));
        $dance = (int) ($isDance[$i] ?? 0) === 1;
    
        $group = $dance ? (int) ($groups[$i] ?? 0) : 0;
        $slot = $group > 0 ? max(1, (int) ($slots[$i] ?? 1)) : 1;
        $key = $group > 0 ? 'G'.$group : 'R'.$i;
    
        if (!isset($program[$key])) {
            $program[$key] = [
              'lp' => count($program) + 1,
              'isDance' => $dance,
              'slots' => [],
            ];
        }
    
        if (!$dance) {
          continue;
        }
    
        // Pobieramy uczestników tylko raz dla danej rundy
        if (!isset($cache[$description])) {
          $cache[$description] = $this->getConflictParticipants($description);
        }
    
        $result = $cache[$description];
        if (!$result['available']) {
            $unavailable[] = [
              'rowId' => $id,
              'lp' => $program[$key]['lp'],
              'description' => $description,
            ];
        }
    
        $program[$key]['slots'][$slot][] = [
          'rowId' => $id,
          'lp' => $program[$key]['lp'],
          'description' => $description,
          'floor' => $floors[$i] ?? 'AB',
          'slot' => $slot,
          'participants' => $result['participants'],
          'potential' => $result['potential'],
        ];
      }
    
      // Funkcja porównująca dwie kategorie
      $compare = function ($a, $b, $type) use (&$conflicts) {
          if ($a['rowId'] === $b['rowId']) {
            return;
          }
    
          $common = array_intersect_key(
            $a['participants'],
            $b['participants']
          );
    
          if (empty($common)) {
            return;
          }
    
          $people = [];
          foreach ($common as $id => $person) {
            $people[] = [
              'id' => $id,
              'name' => $person['name'],
              'numberA' => $person['number'],
              'numberB' => $b['participants'][$id]['number'],
            ];
          }
    
          $conflicts[] = [
              'type' => $type,
              'potential' => $a['potential'] || $b['potential'],
    
              'first' => [
                  'rowId' => $a['rowId'],
                  'lp' => $a['lp'],
                  'description' => $a['description'],
                  'floor' => $a['floor'],
                  'slot' => $a['slot'],
              ],
    
              'second' => [
                  'rowId' => $b['rowId'],
                  'lp' => $b['lp'],
                  'description' => $b['description'],
                  'floor' => $b['floor'],
                  'slot' => $b['slot'],
              ],
    
              'participants' => $people,
          ];
      };
    
      // Analiza punktów programu
      $previous = [];
      foreach ($program as $point) {
          // Przerwa lub inna pozycja nietaneczna
          if (!$point['isDance']) {
              $previous = [];
              continue;
          }
    
          $pointSlots = $point['slots'];
          ksort($pointSlots, SORT_NUMERIC);
          $current = [];
          foreach ($pointSlots as $slot => $rounds) {
              // Kategorie w tym samym zestawie
              for ($i = 0; $i < count($rounds); $i++) {
                  for ($j = $i + 1; $j < count($rounds); $j++) {
    
                      $compare(
                          $rounds[$i],
                          $rounds[$j],
                          'simultaneous'
                      );
                  }
              }
    
              // Kategorie w różnych zestawach tego samego Lp.
              foreach ($current as $a) {
                  foreach ($rounds as $b) {
                      $compare($a, $b, 'slot');
                  }
              }
    
              $current = array_merge($current, $rounds);
          }
          // Dwa kolejne punkty programu
          foreach ($previous as $a) {
              foreach ($current as $b) {
                  $compare($a, $b, 'consecutive');
              }
          }
          $previous = $current;
      }
    
      return response()->json([
          'count' => count($conflicts),
          'conflicts' => $conflicts,
          'unavailable' => $unavailable,
      ]);
    }

    private function getRequiredVotes($round, $danceSign)
    {
        $error = -1;
        $votesRequired = $round->votesRequired;
        if ($round->isFinal) {
            $groups = $this->tournamentHelper->getDanceCouples($round->roundId, $danceSign, $error);
            if (count($groups->couples) > 0) {
                $votesRequired = count($groups->couples[0]);
            }
        }

        return $votesRequired;
    }

    private function calculateJudgesForRound($round, $dance)
    {
        $judgesForRound = $this->tournamentHelper->getJudges($round->roundId);

        foreach ($judgesForRound as $judge) {
            $votes = $this->tournamentHelper->getVotes($round->roundId, $judge->sign, $dance);
            $votesCount = 0;

            foreach ($votes as $vote) {
              if ($vote->note == 'X' or is_numeric($vote->note)) {
                $votesCount++;
              }
            }

            if ($votesCount >= $this->getRequiredVotes($round, $dance)) {
              $judge->completed = true;
            } else {
              $judge->completed = false;
            }
            $this->setJudgeStatus($judge);
            $judge->votes = $votes;
        }
        return $judgesForRound;
    }

    public function showCurrentRound()
    {
      return $this->showRound(0);
    }

    private function getRoundMatrixDances($roundFromDB)
    {
      if (!$roundFromDB || !$roundFromDB->isDance ||
        mb_stripos($roundFromDB->description, 'POKAZOWA', 0, 'UTF-8') !== false) {
        return collect();
      }
    
      $query = Round::where('isDance', 1);
    
      if ((int) $roundFromDB->executionGroup > 0) {
        $query->where('executionGroup', $roundFromDB->executionGroup);
      } 
      else {
        $query->where('description', $roundFromDB->description)
              ->where('type', $roundFromDB->type)
              ->where('floor', $roundFromDB->floor)
              ->where('executionGroup', $roundFromDB->executionGroup)
              ->where('executionSlot', $roundFromDB->executionSlot);
      }
    
      // ID odpowiada rzeczywistej kolejności wysyłania tańców.
      return $query->orderBy('id')->get()->filter(function ($dance) {
        return mb_stripos($dance->description, 'POKAZOWA', 0, 'UTF-8') === false;
      })->values();
    }
    
    // Nazwy są podstawą identyfikacji użytkownika w istniejącej aplikacji.
    // Nie używamy plId2 (nie jest wiarygodnym identyfikatorem wg readJudges()).
    private function roundMatrixJudgeIdentity($judge)
    {
      $normalize = static function ($value) {
        return mb_strtoupper(trim((string) $value), 'UTF-8');
      };
    
      return [
        (string) $judge->sign,
        $normalize($judge->firstName ?? ''),
        $normalize($judge->lastName ?? ''),
      ];
    }
    
    private function getRoundMatrixLayout($roundFromDB)
    {
        $matrix = [
            'columns' => [],
            'rows' => [],
            'panels' => [],
            'categories' => [],
            'warning' => '',
            'signature' => '',
            // Dane wewnętrzne, nie przekazujemy ich w odpowiedzi JSON.
            'sourceRounds' => [],
            'rosters' => [],
        ];
    
        $localDances = $this->getRoundMatrixDances($roundFromDB);
    
        if ($localDances->isEmpty()) {
            return $matrix;
        }
    
        $roundCache = [];
        $panelByRound = [];
        $categoryMap = [];
        $warnings = [];
        $judgeRole = Role::where('name', 'judge')->first();
        $accounts = [];
    
        foreach ($localDances as $localDance) {
            $id = (int) $localDance->id;
            $categoryKey = serialize([
                trim($localDance->description), (string) $localDance->type,
            ]);
    
            if (!array_key_exists($categoryKey, $roundCache)) {
                try {
                    $roundCache[$categoryKey] = $this->tournamentHelper->getRoundWithType(
                        $localDance->description, $localDance->type
                    );
                } catch (\Throwable $exception) {
                    report($exception);
                    $roundCache[$categoryKey] = false;
                }
            }
    
            $round = $roundCache[$categoryKey];
            $panelKey = null;
    
            if ($round) {
                $sourceId = (string) $round->roundId;
    
                if (!array_key_exists($sourceId, $panelByRound)) {
                    $roster = [];
                    $identities = [];
                    $hasUnknownNames = false;
                    $duplicateSign = false;
    
                    try {
                        $roundJudges = $this->tournamentHelper->getJudges($round->roundId) ?: [];
                    } catch (\Throwable $exception) {
                        report($exception);
                        $roundJudges = [];
                    }
    
                    foreach ($roundJudges as $judge) {
                        $sign = (string) $judge->sign;
    
                        if (isset($roster[$sign])) {
                            $duplicateSign = true;
                            break;
                        }
    
                        $identity = $this->roundMatrixJudgeIdentity($judge);
                        $roster[$sign] = clone $judge;
                        $identities[$sign] = $identity;
    
                        if ($identity[1] === '' || $identity[2] === '') {
                            $hasUnknownNames = true;
                        }
                    }
    
                    $panelByRound[$sourceId] = null;
    
                    if ($duplicateSign) {
                        $warnings[] = 'Powtórzona litera sędziego: '.$localDance->description;
                    } elseif (!$roster) {
                        $warnings[] = 'Brak obsady: '.$localDance->description;
                    } else {
                        ksort($identities, SORT_STRING);
                        ksort($roster, SORT_STRING);
    
                        // Identyczny skład = ten sam panel, również gdy kolejność
                        // rekordów w pliku sędziów jest inna.
                        // Puste nazwiska nie pozwalają bezpiecznie łączyć paneli.
                        $panelKey = hash('sha256', serialize([
                            $identities, $hasUnknownNames ? $sourceId : null,
                        ]));
    
                        if (!isset($matrix['panels'][$panelKey])) {
                            $panelIndex = count($matrix['panels']);
                            $label = $panelIndex < 26
                                ? chr(65 + $panelIndex)
                                : 'P'.($panelIndex + 1);
    
                            $matrix['panels'][$panelKey] = [
                                'key' => $panelKey,
                                'index' => $panelIndex,
                                'label' => $label,
                            ];
    
                            $matrix['rosters'][$panelKey] = $identities;
    
                            foreach ($roster as $sign => $judge) {
                                $username = $judge->firstName.' '.$judge->lastName;
                                $judge->id = null;
                                $judge->without_pass = false;
    
                                if ($judgeRole && !empty($judge->firstName) && !empty($judge->lastName)) {
                                    if (!array_key_exists($username, $accounts)) {
                                        $accounts[$username] = $judgeRole->users()
                                            ->where('username', $username)
                                            ->first();
                                    }
    
                                    $user = $accounts[$username];
    
                                    if ($user) {
                                        $judge->id = $user->id;
                                        $judge->without_pass = $user->created_at == $user->updated_at;
                                    }
                                }
    
                                $matrix['rows'][] = [
                                    'key' => $panelKey.':'.$sign,
                                    'panelKey' => $panelKey,
                                    'panelIndex' => $panelIndex,
                                    'sign' => $sign,
                                    'judge' => $judge,
                                ];
                            }
                        }
    
                        $panelByRound[$sourceId] = $panelKey;
                    }
                }
    
                $panelKey = $panelByRound[$sourceId];
            } else {
                // Kolumna zostaje w programie, lecz bez przypisanej obsady.
                $warnings[] = 'Brak danych kategorii: '.$localDance->description;
            }
    
            $matrix['columns'][] = [
                'id' => $id,
                'dance' => (string) $localDance->dance,
                'description' => $localDance->description,
                'panelKey' => $panelKey,
                'closed' => (int) $localDance->closed,
            ];
    
            if ($round && $panelKey !== null) {
                $matrix['sourceRounds'][$id] = $round;
            }
    
            if (!isset($categoryMap[$categoryKey])) {
                $categoryMap[$categoryKey] = [
                    'description' => $localDance->description,
                    'panelKey' => $panelKey,
                ];
            }
        }
    
        // Wspólny sędzia (ta sama litera + imię i nazwisko) zajmuje jeden
        // wiersz, nawet gdy obsady paneli jako całość różnią się.
        // Zostawiamy przypisania do wszystkich jego paneli i ich kont użytkownika.
        $mergedRows = [];
        foreach ($matrix['rows'] as $row) {
            $identity = $this->roundMatrixJudgeIdentity($row['judge']);
    
            // Brak imienia lub nazwiska nie pozwala potwierdzić tożsamości.
            // Znane, różne ID użytkowników również nie mogą zostać scalone.
            $mergeKey = $identity[1] !== '' && $identity[2] !== ''
                ? 'judge:'.hash('sha256', serialize([
                    $identity, $row['judge']->id ?? null,
                ]))
                : 'individual:'.$row['key'];
    
            $panelKey = $row['panelKey'];
    
            if (!isset($mergedRows[$mergeKey])) {
                $row['panelKeys'] = [$panelKey];
                $row['members'] = [$panelKey => $row['judge']];
                $mergedRows[$mergeKey] = $row;
            } else {
                $mergedRows[$mergeKey]['panelKeys'][] = $panelKey;
                $mergedRows[$mergeKey]['members'][$panelKey] = $row['judge'];
            }
        }
    
        $matrix['rows'] = array_values($mergedRows);
    
        // Po wspólnym A wyświetlamy B z panelu A i B z panelu B, itd.
        usort($matrix['rows'], function ($a, $b) {
            return [
                $a['sign'], count($a['panelKeys']) > 1 ? -1 : $a['panelIndex'],
            ] <=> [
                $b['sign'], count($b['panelKeys']) > 1 ? -1 : $b['panelIndex'],
            ];
        });
    
        $matrix['categories'] = array_values($categoryMap);
        $matrix['warning'] = implode(' | ', array_unique($warnings));
    
        // Zmiana składu lub programu wymaga odświeżenia HTML. Ochrona przed
        // użyciem nieaktualnego przypisania panelu podczas odczytu typowań.
        $matrix['signature'] = hash('sha256', serialize([
            array_map(static function ($column) {
                unset($column['closed']);
                return $column;
            }, $matrix['columns']),
            array_map(static function ($row) {
                return [$row['key'], $row['panelKeys']];
            }, $matrix['rows']),
        ]));
    
        return $matrix;
    }

    // Wywoływana wyłącznie w showRound(), nie przy odpytywaniu o typowania.
    private function getRoundModalSections($roundFromDB): array
    {
        if (!$roundFromDB || !$roundFromDB->isDance ||
            (int) $roundFromDB->executionGroup <= 0) {
            return [];
        }
    
        $categories = Round::where('isDance', 1)
            ->where('executionGroup', $roundFromDB->executionGroup)
            ->orderBy('id')
            ->get()
            ->groupBy(static function ($item) {
                return serialize([trim($item->description), (string) $item->type]);
            });
    
        // Dla pojedynczej kategorii zachowujemy dotychczasowe dane i sposób
        // wyświetlania (aktualny i kolejne tańce).
        if ($categories->count() <= 1) {
            return [];
        }
    
        $sections = [];
    
        foreach ($categories as $localDances) {
            $first = $localDances->first();
            // Dla oglądanej kategorii wybrany taniec. Dla każdej pozostałej
            // pierwszy niezakończony, a jeśli zakończona — ostatni.
            $infoDance = $localDances->firstWhere('id', $roundFromDB->id)
                ?? $localDances->first(static fn($item) => !(int) $item->closed)
                ?? $localDances->last();
    
            $floors = $localDances->pluck('floor')->unique()->values();
            $section = [
                'description' => $first->description,
                'floor' => $floors->count() === 1 ? $floors->first() : null,
                'names' => [],
                'dances' => [],
                'participantCount' => null,
                'infoDanceId' => (int) $infoDance->id,
                'infoDance' => (string) $infoDance->dance,
                'infoDanceClosed' => (bool) $infoDance->closed,
                'groupCount' => null,
                'showAdvance' => !str_starts_with(mb_strtoupper(trim($first->description), 'UTF-8'), 'FIN')
                    && mb_stripos($first->description, 'POKAZOWA', 0, 'UTF-8') === false,
                'votes' => null,
                'participantWarning' => '',
                'groupsWarning' => '',
            ];
    
            // Pokazowa korzysta z danych rundy Wstępnej (lub Finału),
            // ale w oknie zachowujemy jej oryginalną nazwę.
            try {
                $sourceDescription = $first->description;
                $showPos = mb_stripos($sourceDescription, 'POKAZOWA', 0, 'UTF-8');
    
                if ($showPos !== false) {
                    $suffix = trim(mb_substr($sourceDescription, $showPos + 8, null, 'UTF-8'));
                    $sourceRound = $this->tournamentHelper->getRoundWithType(
                        'Wstępna '.$suffix, $first->type
                    );
                    if (!$sourceRound) {
                        $sourceRound = $this->tournamentHelper->getRoundWithType(
                            'Finał '.$suffix, $first->type
                        );
                    }
                } else {
                    $sourceRound = $this->tournamentHelper->getRoundWithType(
                        $sourceDescription, $first->type
                    );
                }
            } catch (\Throwable $e) {
                report($e);
                $sourceRound = false;
            }
    
            if (!$sourceRound) {
                $section['participantWarning'] = 'Brak dostępnej rundy w strukturze turnieju.';
                $section['groupsWarning'] = 'Brak dostępnej rundy w strukturze turnieju.';
                $sections[] = $section;
                continue;
            }
    
            // Taka sama definicja Awansu jak w dotychczasowym showRound().
            // Rundy finałowe i pokazowe nie mają awansu.
            $section['showAdvance'] = $section['showAdvance'] && empty($sourceRound->isFinal);
            if ($section['showAdvance'] &&
                isset($sourceRound->votesRequired) &&
                (int) $sourceRound->votesRequired > 0) {
                $section['votes'] = (int) $sourceRound->votesRequired;
            }
    
            // Wszystkie tańce tej kategorii należące do wspólnego punktu,
            // także zakończone. Kolejność zgodna z programem (id).
            $numbers = [];
            $previousGroups = null;
            $sameGroups = true;
            $missingDance = false;
    
            foreach ($localDances as $localDance) {
                $danceName = (string) $localDance->dance;
                if ($danceName === '' ||
                    array_key_exists($danceName, $section['dances'])) {
                    continue;
                }
    
                try {
                    $error = 0;
                    $danceData = $this->tournamentHelper->getDanceCouples(
                        $sourceRound->roundId, $danceName, $error
                    );
                } catch (\Throwable $e) {
                    report($e);
                    $danceData = false;
                }
    
                $section['dances'][$danceName] = $danceData;
    
                if (!$danceData || empty($danceData->couples)) {
                    $sameGroups = false;
                    $missingDance = true;
                    continue;
                }
    
                // Odczyt przed ew. zamianą zestawu na "Stałe".
                if ($danceName === $section['infoDance']) {
                    $section['groupCount'] = count($danceData->couples);
                }
    
                $currentGroups = [];
                foreach ($danceData->couples as $group) {
                    $groupNumbers = [];
                    foreach ($group as $couple) {
                        $number = (string) $couple->number;
                        $numbers[$number] = true;
                        $groupNumbers[] = $number;
                    }
                    sort($groupNumbers, SORT_STRING);
                    $currentGroups[] = $groupNumbers;
                }
    
                // Zachowujemy numerację grup; ich kolejność ma znaczenie.
                if ($previousGroups !== null && $previousGroups !== $currentGroups) {
                    $sameGroups = false;
                }
                $previousGroups = $currentGroups;
            }
    
            if ($sameGroups && count($section['dances']) > 1) {
                $section['dances'] = ['Stałe' => reset($section['dances'])];
            }
    
            // Nie używamy samej listy zgłoszeń kategorii jako obsady rundy:
            // w późniejszej rundzie mogły już odpaść niektóre pary.
            if (empty($numbers)) {
                $section['participantWarning'] = 'Brak danych uczestników tej rundy.';
                if (empty($section['dances'])) {
                    $section['groupsWarning'] = 'Brak dostępnych tańców.';
                }
                $sections[] = $section;
                continue;
            }
    
            $section['participantCount'] = count($numbers);
    
            if ((int) $sourceRound->baseRoundId <= 0) {
                $section['participantWarning'] = 'Brak identyfikatora kategorii źródłowej.';
                $sections[] = $section;
                continue;
            }
    
            try {
                $baseNames = $this->tournamentHelper->getCouples($sourceRound->baseRoundId);
                $foundNumbers = [];
    
                foreach ($baseNames as $couple) {
                    $number = (string) $couple->number;
                    if ($couple->roundId == $sourceRound->baseRoundId &&
                        isset($numbers[$number]) &&
                        !isset($foundNumbers[$number])) {
                        $section['names'][] = $couple;
                        $foundNumbers[$number] = true;
                    }
                }
    
                usort($section['names'], static function ($a, $b) {
                    return strnatcmp((string) $a->number, (string) $b->number);
                });
    
                if (count($foundNumbers) !== count($numbers)) {
                    $section['participantWarning'] = 'Nie udało się odczytać nazwisk dla wszystkich numerów.';
                }
            } catch (\Throwable $e) {
                report($e);
                $section['participantWarning'] = 'Nie udało się odczytać listy uczestników.';
            }
    
            if ($missingDance) {
                $section['participantWarning'] = trim(
                    $section['participantWarning'].' Lista na podstawie dostępnych podziałów.'
                );
            }
    
            $sections[] = $section;
        }
    
        return $sections;
    }



    public function showRound($roundIdFromDB)
    {
        $prevRoundIdFromDB = 0;
        $currentRoundIdFromDB = 0;
        $nextRoundIdFromDB = 0;
    
        $roundFromDB = Round::where('closed', 0)->orderBy('id')->first();
    
        if ($roundFromDB != null) {
            $currentRoundIdFromDB = $roundFromDB->id;
        }
    
        if ($roundIdFromDB == $currentRoundIdFromDB) {
            $roundIdFromDB = 0;
        }
    
        $roundsFromDB = Round::where('isDance', 1)
            ->orderBy('id')
            ->get();
        
        // Zachowujemy aktualny taniec lub wybrany taniec w trybie podglądu.
        $selectedId = (int) $roundIdFromDB > 0
            ? $roundIdFromDB
            : $currentRoundIdFromDB;
        
        $roundFromDB = $roundsFromDB->firstWhere('id', $selectedId);
        
        // Kolejność taka sama jak w numeracji programu.
        if ($roundsFromDB->every(fn($round) => $round->presentationId !== null)) {
            $roundsFromDB = $roundsFromDB->sortBy([
                ['presentationId', 'asc'],
                ['id', 'asc'],
            ])->values();
        }
        
        $pointIndexes = [];
        $pointDances = [];
        $pointByDanceId = [];
        
        foreach ($roundsFromDB as $localDance) {
            // Całe executionGroup stanowi jeden punkt, niezależnie od parkietu,
            // rodzaju panelu, tańca i slotu. Pojedyncza kategoria ma wspólny
            // klucz opisu i parkietu — taki jak w dotychczasowej numeracji.
            if ((int) $localDance->executionGroup > 0) {
                $key = 'group:'.$localDance->executionGroup;
            } else {
                $key = 'round:'.serialize([
                    $localDance->description,
                    $localDance->floor ?? 'AB',
                ]);
            }
        
            if (!isset($pointIndexes[$key])) {
                $pointIndexes[$key] = count($pointDances);
                $pointDances[] = (int) $localDance->id;
            }
        
            $index = $pointIndexes[$key];
            $pointByDanceId[(int) $localDance->id] = $index;
        
            // Gdy nawigacja wróci do aktualnego punktu, przekazujemy ID
            // aktualnie tańczonego tańca. Istniejący showRound() przełączy
            // wtedy roundIdFromDB na 0 i włączy tryb na żywo.
            if ((int) $localDance->id === (int) $currentRoundIdFromDB) {
                $pointDances[$index] = (int) $localDance->id;
            }
        }
        
        $prevRoundIdFromDB = 0;
        $nextRoundIdFromDB = 0;
        
        if ($roundFromDB) {
            $index = $pointByDanceId[(int) $roundFromDB->id] ?? null;
        
            if ($index !== null) {
                $prevRoundIdFromDB = $pointDances[$index - 1] ?? 0;
                $nextRoundIdFromDB = $pointDances[$index + 1] ?? 0;
            }
        }

    
        $roundsToUndo = Round::where('isDance', 1)->where('closed', 1)->orderBy('id')->get();
        $roundDescription = '';
        $roundAlternativeDescription = '';
        $round = false;
        $couplesNo = false;
        $votes = false;
        $error = -1;
        $dance = null;
        $coupleNames = [];
        $groups = [];
        $dances = [];
    
        if ($roundFromDB != null) {
            if (($posit = mb_strpos(mb_strtoupper($roundFromDB->description, 'UTF-8'), 'POKAZOWA')) !== false) {
                $round = $this->tournamentHelper->getRoundWithType(
                    'Wstępna'.mb_substr($roundFromDB->description, $posit + 8, null, 'UTF-8'),
                    $roundFromDB->type
                );
                $roundAlternativeDescription = 'Pamiętaj ręcznie zakończyć ten taniec! Sędziowie go nie oceniają ;)';
            } else {
                $round = $this->tournamentHelper->getRoundWithType(
                    $roundFromDB->description,
                    $roundFromDB->type
                );
                $roundAlternativeDescription = $roundFromDB->alternative_description;
            }
    
            $roundDescription = $roundFromDB->description;
    
            if ($round) {
                $error = 0;
                $dance = $this->tournamentHelper->getDanceCouples(
                    $round->roundId, $roundFromDB->dance, $error
                );
                $coupleNames = $this->tournamentHelper->getCouples($round->baseRoundId);
    
                if ($dance !== false) {
                    $couplesNo = 0;
    
                    if (count($dance->couples)) {
                        foreach ($dance->couples as $group) {
                            $couplesNo += count($group);
                        }
    
                        foreach ($coupleNames as $key => $Name) {
                            $found = false;
    
                            foreach ($dance->couples as $group) {
                                foreach ($group as $couple) {
                                    if ($couple->number == $Name->number &&
                                        $round->baseRoundId == $Name->roundId) {
                                        $found = true;
                                        break 2;
                                    }
                                }
                            }
    
                            if (!$found) {
                                unset($coupleNames[$key]);
                            }
                        }
    
                        $pos = array_search($roundFromDB->dance, $round->dances, true);
    
                        if ($pos !== false) {
                            foreach (array_slice($round->dances, $pos) as $danceName) {
                                if ($danceName === $roundFromDB->dance) {
                                    $danceData = $dance;
                                } else {
                                    $danceError = 0;
                                    $danceData = $this->tournamentHelper->getDanceCouples(
                                        $round->roundId, $danceName, $danceError
                                    );
                                }
    
                                $dances[$danceName] = $danceData;
                                $groups[$danceName] = $danceData !== false ? count($danceData->couples) : 0;
                            }
                        }
    
                        $votes = $round->votesRequired;
                    } else {
                        $round = false;
                        $roundAlternativeDescription = 'Nie ustalona liczba grup lub nie wygenerowany podział, prawdopodobnie są wyszarzone przyciski ("Typy" i "Karty") dla tej rundy.';
                    }
                } elseif ($error == 0) {
                    $round = false;
                    $roundAlternativeDescription = 'Brak tańca "'.$roundFromDB->dance.'" w rundzie.';
                } else {
                    $round = false;
                    $roundAlternativeDescription = 'Nie ustalona liczba grup (wyszarzone "Typy", "Karty") lub nie wygenerowany podział na grupy w tej rundzie.';
                }
            } else {
                $roundAlternativeDescription = 'Brak zamkniętej lub zdefiniowanej rundy "'.$roundDescription.'" w strukturze turnieju.';
            }
    
            if (count($dances) > 1) {
                $sameGroups = true;
                $previousGroups = null;
    
                foreach ($dances as $danceData) {
                    if (!$danceData || empty($danceData->couples)) {
                        $sameGroups = false;
                        break;
                    }
    
                    $currentGroups = [];
    
                    foreach ($danceData->couples as $group) {
                        $numbers = [];
    
                        foreach ($group as $couple) {
                            $numbers[] = (string) $couple->number;
                        }
    
                        sort($numbers, SORT_STRING);
                        $currentGroups[] = $numbers;
                    }
    
                    if ($previousGroups !== null && $previousGroups !== $currentGroups) {
                        $sameGroups = false;
                        break;
                    }
    
                    $previousGroups = $currentGroups;
                }
    
                if ($sameGroups) {
                    $dances = ['Stałe' => reset($dances)];
                }
            }
        } else {
            $roundDescription = 'Koniec programu lub nie pobrany następny.';
            $roundAlternativeDescription = 'Wczytaj nowy program albo .. się pakuj Mistrzu, znów się udało :))';
        }
    
        $roundsToClose = Round::distinct()->where('isDance', 1)
            ->where('closed', 1)->groupBy('description')->orderBy('id')->get();
    
        // Jedna macierz dla wszystkich kategorii połączonych w executionGroup.
        // Nawet jeśli inna kategoria nie ma jeszcze podziału, jej kolumna będzie
        // dostępna jako oczekująca lub bez danych.
        $roundMatrix = $this->getRoundMatrixLayout($roundFromDB);
        $roundModalSections = $this->getRoundModalSections($roundFromDB);
    
        if ($round) {
            return view('admin.round')
                ->with('round', $round)
                ->with('roundDescription', $roundDescription)
                ->with('roundAlternativeDescription', $roundAlternativeDescription)
                ->with('roundsToClose', $roundsToClose)
                ->with('roundsToUndo', $roundsToUndo)
                ->with('localRoundId', $roundFromDB->id)
                ->with('danceName', $roundFromDB->dance)
                ->with('roundIdFromDB', $roundIdFromDB)
                ->with('prevRoundIdFromDB', $prevRoundIdFromDB)
                ->with('nextRoundIdFromDB', $nextRoundIdFromDB)
                ->with('couples', $couplesNo)
                ->with('groups', $groups)
                ->with('votes', $votes)
                ->with('dances', $dances)
                ->with('names', $coupleNames)
                ->with('roundMatrix', $roundMatrix)
                ->with('roundModalSections', $roundModalSections);
        }
    
        return view('admin.round')
            ->with('round', null)
            ->with('roundDescription', $roundDescription)
            ->with('roundAlternativeDescription', $roundAlternativeDescription)
            ->with('roundsToClose', $roundsToClose)
            ->with('roundsToUndo', $roundsToUndo)
            ->with('localRoundId', $roundFromDB != null ? $roundFromDB->id : null)
            ->with('danceName', $roundFromDB != null ? $roundFromDB->dance : null)
            ->with('roundIdFromDB', $roundIdFromDB)
            ->with('prevRoundIdFromDB', $prevRoundIdFromDB)
            ->with('nextRoundIdFromDB', $nextRoundIdFromDB)
            ->with('couples', null)
            ->with('groups', false)
            ->with('votes', false)
            ->with('dances', false)
            ->with('names', false)
            ->with('musicProgram', false)
            ->with('roundMatrix', $roundMatrix)
            ->with('roundModalSections', $roundModalSections);
    }


    private function getMusicProgram($programItems)
    {
        $musicProgram = [];
    
        foreach ($programItems as $itemIndex => $item) {
            $categories = [];
            $presentations = [];
    
            foreach ($item['rounds'] as $round) {
                $categories[] = [
                    'description' => $round->description,
                    'floor' => $round->floor ?? 'AB',
                    'slot' => $round->executionSlot ?? 1,
                    'group' => $round->executionGroup ?? null,
                ];
    
                if (!$round->isDance) {
                    continue;
                }
    
                foreach ($round->dances as $dance) {
                    $presentationId = $dance['presentationId']
                        ?? $dance['danceId'];
    
                    $groups = max(1, (int) (
                        $dance['groups'] ?? $round->groups ?? 1
                    ));
    
                    if (!isset($presentations[$presentationId])) {
                        $presentations[$presentationId] = [
                            'dance' => $dance['dance'],
                            'groups' => $groups,
                        ];
                    } else {
                        $presentations[$presentationId]['groups'] = max(
                            $presentations[$presentationId]['groups'],
                            $groups
                        );
                    }
                }
            }
    
            ksort($presentations, SORT_NUMERIC);
    
            $dances = [];
    
            foreach ($presentations as $presentation) {
                for ($i = 0; $i < $presentation['groups']; $i++) {
                    $dances[] = $presentation['dance'];
                }
            }
    
            $musicProgram[] = [
                'lp' => $itemIndex + 1,
                'categories' => $categories,
                'dances' => $dances,
            ];
        }
    
        return $musicProgram;
    }
    public function postCloseRound()
    {
        $roundId = request()->input('roundToClose');
        $result = true;
        $roundFromDB = Round::find($roundId);
        $round = $this->tournamentHelper->getRoundWithType($roundFromDB->description, $roundFromDB->type);
        if ($round !== false) {
            $result = $this->tournamentHelper->saveVotesToDatabase($round->roundId);
        }
        if ($result) {
            return redirect('admin/round')->with('success', 'Dane do rundy: '.$roundFromDB->description.' zostały zapisane poprawnie.');
        } else {
            return redirect('admin/round')->with('alert', 'Dane do rundy: '.$roundFromDB->description.' nie zostały zapisane.');
        }
    }

    public function isNewRound()
    {
        return $this->getRoundResult(0);
    }

    public function getRoundResult($roundIdFromDB)
    {
        $live = (int) $roundIdFromDB <= 0;
    
        $roundFromDB = $live
            ? Round::where('closed', 0)->orderBy('id')->first()
            : Round::where('isDance', 1)->find($roundIdFromDB);
    
        $result = [
            'error' => 'false',
            'newRound' => 'false',
            'localRoundId' => $roundFromDB ? (int) $roundFromDB->id : null,
            'judges' => [],
            'danceResults' => [],
            'matrixJudges' => [],
            'matrixSignature' => '',
        ];
    
        if (!$roundFromDB) {
            return Response::json($result);
        }
    
        $viewRoundId = request()->query('viewRoundId');
    
        if ($live && $viewRoundId !== null &&
            (int) $viewRoundId !== (int) $roundFromDB->id) {
            $result['newRound'] = 'true';
            return Response::json($result);
        }
    
        $matrix = $this->getRoundMatrixLayout($roundFromDB);
        $result['matrixSignature'] = $matrix['signature'];
    
        if ($matrix['warning'] !== '') {
            $result['message'] = $matrix['warning'];
        }
    
        if (!$matrix['columns']) {
            return Response::json($result);
        }
    
        $viewSignature = request()->query('viewMatrixSignature');
        if ($viewSignature !== null && $viewSignature !== '' &&
            $viewSignature !== $matrix['signature']) {
            return Response::json($result);
        }
    
        $rowByKey = [];
        foreach ($matrix['rows'] as $row) {
            foreach ($row['panelKeys'] as $panelKey) {
                $rowByKey[$panelKey.':'.$row['sign']] = $row;
            }
        }
    
        $statusByRow = [];
        $canCloseCurrent = false;
        $currentId = (int) $roundFromDB->id;
    
        foreach ($matrix['columns'] as $column) {
            $id = $column['id'];
            $panelKey = $column['panelKey'];
            $round = $matrix['sourceRounds'][$id] ?? false;
            $danceJudges = [];
    
            $requiredVotes = null;
            if ($round && $panelKey !== null) {
                try {
                    $requiredVotes = $this->getRequiredVotes($round, $column['dance']);
                } catch (\Throwable $exception) {
                    report($exception);
                    $result['message'] = 'Brak danych tańca: '.$column['description'].', '.$column['dance'];
                }
            }
    
            if ($id === $currentId && $round && $panelKey !== null &&
                (!is_numeric($requiredVotes) || $requiredVotes <= 0)) {
                $result['message'] = 'Brak ustalonej liczby wymaganych typowań.';
            }
    
            if ($round && $panelKey !== null && is_numeric($requiredVotes) && $requiredVotes > 0) {
                // Każda kolumna korzysta z własnej rzeczywistej rundy.
                try {
                    $judges = $this->calculateJudgesForRound($round, $column['dance']);
                } catch (\Throwable $exception) {
                    report($exception);
                    $judges = [];
                    $result['message'] = 'Nie udało się odczytać typowań: '.$column['description'].', '.$column['dance'];
                }
                $expected = $matrix['rosters'][$panelKey];
                $received = [];
                $valid = true;
    
                foreach (($judges ?: []) as $judge) {
                    $sign = (string) $judge->sign;
    
                    // Nie dopuszczamy pomylenia głosów ani podwójnej litery.
                    if (isset($received[$sign]) ||
                        !isset($expected[$sign]) ||
                        $expected[$sign] !== $this->roundMatrixJudgeIdentity($judge)) {
                        $valid = false;
                        continue;
                    }
    
                    $received[$sign] = true;
                    $rowKey = $panelKey.':'.$sign;
                    $snapshot = clone $judge;
                    if (is_array($snapshot->votes)) {
                        // Niezależna kopia typowań, także gdy helper używa cache.
                        $snapshot->votes = array_map(static function ($vote) {
                            return is_object($vote) ? clone $vote : $vote;
                        }, $snapshot->votes);
                    }
                    $account = $rowByKey[$rowKey]['members'][$panelKey];
                    $snapshot->id = $account->id;
                    $snapshot->without_pass = $account->without_pass;
                    $danceJudges[] = $snapshot;
                }
    
                $valid = $valid && count($received) === count($expected);
    
                if (!$valid) {
                    $danceJudges = [];
                    $result['message'] = $result['message'] ?? 'Niepełne dane sędziów – ponawiam odczyt.';
                }
    
                foreach ($danceJudges as $snapshot) {
                    // Współdzielony wiersz ma jeden klucz, niezależnie od panelu.
                    $rowKey = $rowByKey[$panelKey.':'.$snapshot->sign]['key'];
    
                    // Stan urządzenia aktualizujemy dla obu paneli. Dla aktywnego
                    // panelu preferujemy dane z właśnie obsługiwanego tańca.
                    if (!isset($statusByRow[$rowKey]) || $id === $currentId) {
                        $statusByRow[$rowKey] = $snapshot;
                    }
                }
    
                if ($id === $currentId && $valid && count($danceJudges) > 0) {
                    $result['judges'] = $danceJudges;
                    $canCloseCurrent = true;
    
                    foreach ($danceJudges as $judge) {
                        if (!$judge->completed) {
                            $canCloseCurrent = false;
                            break;
                        }
                    }
                }
            }
    
            $result['danceResults'][] = [
                'id' => $id,
                'dance' => $column['dance'],
                'description' => $column['description'],
                'closed' => $column['closed'],
                'panelKey' => $panelKey,
                'judges' => $danceJudges,
            ];
        }
    
        foreach ($statusByRow as $rowKey => $judge) {
            $result['matrixJudges'][] = [
                'key' => $rowKey,
                'judge' => $judge,
            ];
        }
    
        // Zamykanie wyłącznie bieżącego tańca; przyszłe i historyczne tylko
        // odczytujemy. Nie zmieniamy sposobu wysyłania typowań do Androida.
        if ($live && !$roundFromDB->closed && $canCloseCurrent) {
            $roundFromDB->closed = true;
            $roundFromDB->save();
            $result['newRound'] = 'true';
        }
    
        return Response::json($result);
    }

    public function forceCloseDance($roundId)
    {
        $roundFromDB = Round::find($roundId);
        $roundFromDB->closed = true;
        $roundFromDB->save();

        return redirect('admin/round');
    }

    public function undoRound()
    {
        $roundId = request()->input('roundToUndo');
        $judgeSign = request()->input('judgeToUndo');
        if ($judgeSign == null) {
            $judgeSign = '';
        }

        $roundFromDB = Round::find($roundId);

        $round = $this->tournamentHelper->getRoundWithType($roundFromDB->description, $roundFromDB->type);

        if ($round != false) {
            $this->tournamentHelper->clearVotes($round->roundId, $roundFromDB->dance, $judgeSign);
        }
        $roundFromDB->closed = false;
        $roundFromDB->save();

        return redirect('admin/round');
    }

    public function showHelp()
    {
        $rounds = $this->tournamentHelper->getRounds();

        return view('admin.help')
            ->with('rounds', $rounds);
    }

    public function showUtils($userId)
    {
        $user = User::find($userId);
        $xmlVersion = simplexml_load_file('version.xml');
        $votes = $this->tournamentHelper->checkVotesFile();
        $rounds = $this->tournamentHelper->getRounds();
        $tournamentDirectory = iconv('CP1250', 'UTF-8', Cache::get('tournamentDirectory'));

        return view('admin.utils')
            ->with('user', $user)
            ->with('version', $xmlVersion)
            ->with('tournamentDirectory', $tournamentDirectory)
            ->with('votes', $votes)
            ->with('eventId', $this->tournamentHelper->getEventId())
            ->with('rounds', $rounds);
    }

    public function showReport()
    {
        $baseRounds = $this->tournamentHelper->getBaseRounds();
        $isManual = [];
        $classToModify = Config::get('ptt.classModifyResult');
        $scheduleParts = $this->tournamentHelper->getPartsCSV();
        foreach ($classToModify as $idx => $class) {
            $classToModify[$idx] = mb_strtoupper($class, 'UTF-8');
        }

        foreach ($baseRounds as $round) {
            $round->idx = 0;
            foreach ($scheduleParts as $index => $category) {
                if (mb_strpos(mb_strtoupper($round->className, 'UTF-8'), 'H.') !== false) {
                    $round->className = 'H';
                }
                $name = $round->categoryName.' '.$round->className.' '.$round->styleName;
                if (mb_strpos(mb_strtoupper($name, 'UTF-8'), mb_strtoupper($category->name, 'UTF-8')) !== false) {
                    $round->positionW = $category->part;
                    $round->idx = $index;
                }
            }
            if (! $round->positionW) { // undefined link to O block
                $round->positionW = '0';
            }
        }
        if ($scheduleParts) {
            usort($baseRounds, function ($a, $b): int {
                return ($a->positionW <=> $b->positionW) ?: ($a->idx <=> $b->idx);
            });
        }
        foreach ($baseRounds as $round) {
            if (in_array(mb_strtoupper($round->className, 'UTF-8'), $classToModify)) {
                $isManual[] = true;
            } else {
                $isManual[] = false;
            }
        }
        $blockStats = [];

        foreach ($baseRounds as $round) {
            $block = $round->positionW;
        
            if (!isset($blockStats[$block])) {
                $blockStats[$block] = [
                    'categories' => 0,
                    'participants' => 0,
                ];
            }
        
            $blockStats[$block]['categories']++;
            $blockStats[$block]['participants'] += (int) $round->baseNumberOfCouples;
        }

        $result = $this->tournamentHelper->getEventId();
        if (empty($result)) {
            return view('admin.report')
                ->with('baseRounds', $baseRounds)
                ->with('isManual', $isManual)
                ->with('eventId', 'Brak numeru imprezy w programie PTT. Wczytaj prawidłowy plik Baza.csv.')
                ->with('listyCSV', false)
                ->with('blockStats', $blockStats);
        } elseif (! $this->tournamentHelper->existListyCSV()) {
            return view('admin.report')
                ->with('baseRounds', $baseRounds)
                ->with('isManual', $isManual)
                ->with('eventId', false)
                ->with('listyCSV', 'Brak pliku Listy_'.$result.'.csv w katalogu turnieju lub jest uszkodzony albo nieprawidłowy format.')
                ->with('blockStats', $blockStats);
        } else {
            return view('admin.report')
                   ->with('baseRounds', $baseRounds)
                   ->with('isManual', $isManual)
                   ->with('listyCSV', false)
                   ->with('eventId', false)
                   ->with('blockStats', $blockStats);
        }
    }

    private static function comparePosition($a, $b)
    {
        if ($a->resultPosition == $b->resultPosition) {
            return $a->number > $b->number ? 1 : -1;
        }
        if (intval($a->resultPosition) > intval($b->resultPosition)) {
            return 1;
        }

        return -1;
    }

    public function showReportSet($roundId)
    {
        $round = $this->tournamentHelper->getBaseRound(intval($roundId));
        $couples = $this->tournamentHelper->getCouples($round->roundId);
        usort($couples, [$this, 'comparePosition']);
        $positionsRange3 = Config::get('ptt.PositionRange_3');
        $positionsRange4 = Config::get('ptt.PositionRange_4');
        $positionswithHonour = Config::get('ptt.PositionRange_1withHonour');
        foreach ($positionsRange3 as $idx => $pos) {
            $positionsRange3[$idx] = mb_strtoupper($pos, 'UTF-8');
        }
        foreach ($positionsRange4 as $idx => $pos) {
            $positionsRange4[$idx] = mb_strtoupper($pos, 'UTF-8');
        }

        if (in_array(mb_strtoupper($round->className, 'UTF-8'), $positionsRange4)) {
            $numberOfPositions = 4;
        } elseif (in_array(mb_strtoupper($round->className, 'UTF-8'), $positionsRange3)) {
            $numberOfPositions = 3;
        } else {
            $numberOfPositions = 2;
        }

        return view('admin.reportSet')
            ->with('numberOfPositions', $numberOfPositions)
            ->with('withHonour', in_array(mb_strtoupper($round->className, 'UTF-8'), $positionswithHonour))
            ->with('round', $round)
            ->with('couples', $couples);
    }

    public function setReport()
    {
        $numbers = request()->input('coupleNumber');
        $roundId = intval(request()->input('roundId'));
        $results = [];
        $table = 0;
        foreach ($numbers as $number) {
            if (strncmp($number, 'position', 8) === 0) {
                $table = intval($number[8]);
            } else {
                $result = new ManualResult;
                $result->roundId = $roundId;
                $result->coupleNumber = $number;
                $result->position = $table;
                $results[] = $result;
            }
        }
        $this->tournamentHelper->setManualResults($results);

        return redirect('admin/report');
    }

    public function generateReport()
    {
        $rounds = [];
        // $baseRounds = request()->input('roundId');
        $baseRounds = request()->old('roundId');
        if ($baseRounds != null) {
            foreach ($baseRounds as $round) {
                if (filter_var(request()->old($round), FILTER_VALIDATE_BOOLEAN) == 1) {
                    $rounds[] = $round;
                }
            }
        }
        if ($this->tournamentHelper->createReportFile($rounds)) {
            return redirect()->back()->with('status', 'success');
        } else {
            return redirect()->back()->with('status', 'error');
        }
    }

    public function reportRoundData()
    {
      $rounds = [];
      $baseRounds = request()->old('roundId');
      if ($baseRounds != null) {
          foreach ($baseRounds as $round) {
              if (filter_var(request()->old($round), FILTER_VALIDATE_BOOLEAN) == 1) {
                  $rounds[] = $round;
              }
          }
      }
      if (count($rounds) == 0) {
          return redirect('admin/report');
      }

      $Program = [];
      $program_base = $this->getCompressedProgram();
      foreach ($rounds as $index) {
          $round = $this->tournamentHelper->getBaseRound(intval($index));
          $name = $round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;

          $round->description = $name;
          $couples = $this->tournamentHelper->getCouples(intval($index));
          if (count($couples) > 0) { // only defined rounds with selected couples
              $Program[] = $round;
          }
      }

      foreach ($Program as $index => $round) {
        if (mb_strpos($round->roundName, '1/') !== false) { // add next rounds, without final
          $round_no = intval(mb_substr($round->roundName, 2, 2));
          $round_copy = clone $round;
          unset($Program[$index]);
          $Program[] = $round_copy;
          // maybe redance for this round
          $name = $round->roundName.' '.$round->categoryName.' '.$round->className.' '.$round->styleName;
          foreach ($program_base as $programRound) {
              if (mb_strpos($programRound->description, $name, 0, 'UTF-8') === false) {
                  continue;
              }
              if (mb_strpos($programRound->description, 'Baraż', 0, 'UTF-8') !== false) {
                  $round_redance = clone $round;
                  $round_redance->description = $round_redance->description.' Baraż';
                  $round_redance->baseNumberOfCouples = 0;
                  $Program[] = $round_redance;
                  break;
              }
          }
          do {
              $round_no = ($round_no / 2);
              $new_round = clone $round_copy;
              if ($round_no == 1) {
                  break;
              }// $new_round->roundName = 'Finał';
              else {
                  $new_round->roundName = '1/'.$round_no.' Finału';
              }
              $name = $new_round->roundName.' '.$round_copy->categoryName.' '.$round_copy->className.' '.$round_copy->styleName;
              $new_round->description = $name;
              $new_round->baseNumberOfCouples = 0;
              $Program[] = $new_round;
          } while ($round_no != 1);
        }
      }
      $data = array_values($Program);
      $Program = array_combine(array_keys($data), $data);

      return view('admin.reportRoundData')
          ->with('program', $Program);
    }

    public function reportCouples() 
    { 
      $rounds = [];
      $baseRounds = request()->old('roundId');

      if ($baseRounds != null) {
        foreach ($baseRounds as $round) {
          if (filter_var(request()->old($round), FILTER_VALIDATE_BOOLEAN)) {
              $rounds[] = $round;
          }
        }
      }

      if (count($rounds) === 0) {
        return redirect('admin/report');
      }

      $compressedProgram = $this->getCompressedProgram();
      // ====== NORMALIZACJA ======
      $normalize = function ($txt) {
        $txt = mb_strtoupper(trim($txt ?? ''), 'UTF-8');
        $txt = str_replace(['-', '–', '—'], ' ', $txt);
        $txt = preg_replace('/\s+/u', ' ', $txt);

        return trim($txt);
      };

      $normalizeStyle = function ($style) use ($normalize) {
        $style = $normalize($style);

        if (mb_strpos($style, 'KOMB') !== false) {
            return 'KOMB';
        }

        if (mb_strpos($style, 'LAT') !== false) {
            return 'LAT';
        }

        if (mb_strpos($style, 'ST') !== false) {
            return 'ST';
        }

        return $style;
      };

      // ====== WYBRANE KATEGORIE ======
      $selectedRounds = [];
      foreach ($rounds as $roundId) {
        $round = $this->tournamentHelper->getBaseRound((int) $roundId);

        if (mb_strpos($normalize($round->styleName), 'KOMB') !== false) {
            $round->styleName = 'Komb.';
        }

        $round->description =
            $round->categoryName.' '.$round->className.' '.$round->styleName;

        $round->sortKey = $normalize(
            $round->categoryName.' '.
            $round->className.' '.
            $normalizeStyle($round->styleName)
        );

        $round->shortKey = $round->sortKey;

        $selectedRounds[] = $round;
      }

      // ====== KOLEJNOŚĆ WG PROGRAMU ======
      // Pierwsze wystąpienie kategorii decyduje o kolejności.
      $programOrder = [];
      foreach ($compressedProgram ?? [] as $idx => $item) {
        if (empty($item->description)) {
            continue;
        }

        $programDesc = $normalize($item->description);

        foreach ($selectedRounds as $round) {
            if (isset($programOrder[$round->sortKey])) {
                continue;
            }

            if (mb_strpos($programDesc, $round->shortKey) !== false) {
                $programOrder[$round->sortKey] = $idx;
            }
        }
      }

      // ====== NUMERY STARTOWE ======
      $rows = [];
      foreach ($selectedRounds as $index => $round) {
        $couples = $this->tournamentHelper->getCouples($round->baseRoundId);
        $numbers = [];

        foreach ($couples as $couple) {
            if (!empty($couple->number)) {
                $numbers[] = (int) $couple->number;
            }
        }

        sort($numbers);
        $numbers = array_values(array_unique($numbers));

        $foundInProgram = isset($programOrder[$round->sortKey]);

        $rows[] = [
            'inProgram'   => $foundInProgram,
            'order'       => $foundInProgram
                ? $programOrder[$round->sortKey]
                : PHP_INT_MAX,
            'originalOrder' => $index,
            'description' => $round->description,
            'count'       => count($numbers),
            'numbers'     => $numbers,
        ];
      }

      // ====== SORTOWANIE ======
      usort($rows, function ($a, $b) {

        // Najpierw kategorie występujące w programie
        if ($a['inProgram'] !== $b['inProgram']) {
            return $a['inProgram'] ? -1 : 1;
        }

        // Kategorie z programu wg pierwszego wystąpienia
        if ($a['inProgram']) {
            $result = $a['order'] <=> $b['order'];

            if ($result !== 0) {
                return $result;
            }
        }

        // Pozostałe kategorie w kolejności pierwotnej
        return $a['originalOrder'] <=> $b['originalOrder'];
      });

      return view('admin.reportCouples')
        ->with('rows', $rows);
    }
    public function reportClubs()
    {
        $rounds = [];
        $baseRounds = request()->old('roundId');
        if ($baseRounds != null) {
            foreach ($baseRounds as $round) {
                if (filter_var(request()->old($round), FILTER_VALIDATE_BOOLEAN) == 1) {
                    $rounds[] = $round;
                }
            }
        }
        if (count($rounds) == 0) {
            return redirect('admin/report');
        }

        $scheduleParts = $this->tournamentHelper->getPartsCSV();
        $PartsNo = [];
        $PartsStr = 'BLOKU ';

        $clubs = [];
        foreach ($rounds as $index) {
            $round = $this->tournamentHelper->getBaseRound(intval($index));
            if ($round) {
                $round->description = $round->categoryName.' '.$round->className.' '.$round->styleName;
                foreach ($scheduleParts as $category) {
                    if (mb_strpos(mb_strtoupper($round->description, 'UTF-8'), mb_strtoupper($category->name, 'UTF-8')) !== false) {
                        if (! in_array($category->part, $PartsNo)) {
                            $PartsNo[] = $category->part;
                            if (count($PartsNo) == 1) {
                                $PartsStr .= $category->part;
                            } else {
                                $PartsStr .= ', '.$category->part;
                            }
                        }
                    }
                }
                $couples = $this->tournamentHelper->getCouples($round->baseRoundId);
                if (count($couples) == 0) {
                    continue;
                } else {
                    foreach ($couples as $couple) {
                        if (count($clubs) == 0) {
                            $new_club = new Club;
                            $new_club->club = $couple->club;
                            $new_club->country = $couple->country;
                            $clubs[] = $new_club;

                            continue;
                        }
                        $found = false;
                        foreach ($clubs as $club) {
                            if (mb_strtoupper($couple->club, 'UTF-8') == mb_strtoupper($club->club, 'UTF-8')) {
                                if ($couple->country == '') {
                                    $found = true;
                                } elseif ($club->country == '') {
                                    $club->country = $couple->country;
                                    $found = true;
                                } elseif ($club->country != $couple->country) {// two clubs from different countries??
                                    break;
                                } else {
                                    $found = true;
                                    break;
                                }
                            }
                        }
                        if ($found == false) {
                            $new_club = new Club;
                            $new_club->club = $couple->club;
                            $new_club->country = $couple->country;
                            $clubs[] = $new_club;
                        }
                    }
                }
            } // if
        } // foreach
        asort($clubs);

        return view('admin.reportClubs')
            ->with('clubs', $clubs)
            ->with('parts', $PartsStr);
    }

    public function reportOpenClubs()
    {
        $baseRounds = request()->old('roundId');
        $roundsFromPTT = $this->tournamentHelper->getRounds();

        $rounds = [];
        if ($baseRounds != null) {
            foreach ($baseRounds as $index) {
                if (filter_var(request()->old($index), FILTER_VALIDATE_BOOLEAN) == 1) {
                    $round = $this->tournamentHelper->getBaseRound(intval($index));
                    $rounds[] = $round->baseRoundId;
                }
            }
        }
        if (count($rounds) == 0) {
            return redirect('admin/report');
        }
        if (count($roundsFromPTT) == 0) {
            return redirect('admin/report');
        }

        $clubs = [];
        foreach ($roundsFromPTT as $ptt) {
            if ($ptt->isClosed == 0) {
                $found = false;
                foreach ($rounds as $baseId) {
                    if ($ptt->baseRoundId == $baseId) {
                        $found = true;
                        break;
                    }
                }
                if ($found == true) {
                    $coupleNames = $this->tournamentHelper->getCouplesInRound($ptt);
                    if (count($coupleNames) > 0) {
                        foreach ($coupleNames as $couple) {
                            $found = false;
                            foreach ($clubs as $club) {
                                if (mb_strtoupper($couple->club, 'UTF-8') == mb_strtoupper($club->club, 'UTF-8')) {
                                    if ($couple->country == '') {
                                        $found = true;
                                    } elseif ($club->country == '') {
                                        $club->country = $couple->country;
                                        $found = true;
                                    } elseif ($club->country != $couple->country) {// two clubs from different countries??
                                        break;
                                    } else {
                                        $found = true;
                                        break;
                                    }
                                }
                            }
                            if ($found == false) {
                                $new_club = new Club;
                                $new_club->club = $couple->club;
                                $new_club->country = $couple->country;
                                $clubs[] = $new_club;
                            }
                        }
                    }
                }
            }
        }
        asort($clubs);

        return view('admin.reportClubsOpen')
            ->with('clubs', $clubs);
    }

    public function reportLists()
    {
        $rounds = [];
        $baseRounds = request()->old('roundId');
        if ($baseRounds != null) {
          foreach ($baseRounds as $round) {
            if (filter_var(request()->old($round), FILTER_VALIDATE_BOOLEAN) == 1) {
              $rounds[] = $round;
            }
          }
        }
        if (count($rounds) == 0) {
          return redirect('admin/report');
        }

        $scheduleParts = $this->tournamentHelper->getPartsCSV();
        $partsMap = [];
        foreach ($scheduleParts as $item) {
          $partsMap[mb_strtoupper($item->name, 'UTF-8')] = $item->part;
        }
        $groups = [];
        foreach( $rounds as $index) {
          $round = $this->tournamentHelper->getBaseRound(intval($index));
          $key = $round->categoryName . ' ' . $round->className;
          $groups[$key]['category'] = $round->categoryName;
          if( mb_strpos(mb_strtoupper($round->className, 'UTF-8'), 'H.') !== false )
            $groups[$key]['class'] = 'H';
          else
            $groups[$key]['class'] = $round->className;
          if( mb_strpos(mb_strtoupper($round->styleName, 'UTF-8'), 'KOMB') !== false ){
            $groups[$key]['styles'][] = 'Komb';
            $groups[$key]['styleCounts']['Komb'] = $round->baseNumberOfCouples;
          }
          else {
            $groups[$key]['styles'][] = $round->styleName;
            $groups[$key]['styleCounts'][$round->styleName] = $round->baseNumberOfCouples;
          }
          $groups[$key]['rounds'][] = $round;
        }

        $tables = [];
        foreach ($groups as $key => $group) {
          $styles = array_values(array_unique($group['styles']));
          $players = [];
          foreach ($group['rounds'] as $round) {
            $couples = $this->tournamentHelper->getCouples($round->baseRoundId);
            foreach( $couples as $couple) {
              $playerKey = $couple->plIdA.' '.$couple->plIdB;
              if( !isset($players[$playerKey]) ) {
                $players[$playerKey] = [
                  'couple_names' => [
                    $couple->lastNameA.' '.$couple->firstNameA,
                    $couple->lastNameB.' '.$couple->firstNameB ],
                  'club' => $couple->club,
                  'country' => $couple->country,
                  'start_no' => $couple->number,
                  'styles' => []
                ];
              }
              if( mb_strpos(mb_strtoupper($round->styleName, 'UTF-8'), 'KOMB') !== false )
                $players[$playerKey]['styles']['Komb'] = true;
              else
                $players[$playerKey]['styles'][$round->styleName] = true;
            }
          }

          $players = array_values($players);
          usort($players, function ($a, $b) {
            return $a['start_no'] <=> $b['start_no'];
          });

          $styles = $group['styles']; // np. ["Standard", "Latin", "Kombinacja"]
          $displayStyles = [];
          foreach ($styles as $style) {
              $display = $style;
              $displayStyles[$style] = $display;
          }

          $styleParts = [];
          foreach ($styles as $style) {
              $fullName = $group['category'] . ' ' . $group['class'] . ' ' . $style;
              $styleParts[$style] = $partsMap[mb_strtoupper($fullName, 'UTF-8')] ?? '';
          }
          $rows = [];
          $lp = 1;

          foreach ($players as $p) {
              $row = [
                  'lp' => $lp++,
                  'couple_names' => $p['couple_names'],
                  'club' => $p['club'],
                  'country' => $p['country']
              ];
            foreach ($styles as $style) {
              $row[$style] = isset($p['styles'][$style]) ? $p['start_no'] : '';
            }
            $rows[] = $row;
          }
          // 2 PUSTE REKORDY ZAPASOWE
          for ($i = 0; $i < 2; $i++) {
            $row = [
              'lp' => $lp++,
              'couple_names' => ['', ''],
              'club' => '',
              'country' => ''
            ];

            foreach ($styles as $style) {
              $row[$style] = '';
            }
          $rows[] = $row;
        }

        // =====================================================
          $tables[$key] = [
              'category' => $group['category'],
              'class' => $group['class'],
              'styleParts' => $styleParts,
              'displayStyles' => $displayStyles,
              'headers' => array_merge(['lp', 'couple_names', 'club'], $styles),
              'styleCounts' => $group['styleCounts'],
              'rows' => $rows
          ];
        }
        return view('admin.reportLists')
            ->with('tables', $tables);
    }

    public function reportCouplesConflict()
    {
      $rounds = [];
      $baseRounds = request()->old('roundId');
    
      if ($baseRounds != null) {
        foreach ($baseRounds as $round) {
          if (filter_var(request()->old($round), FILTER_VALIDATE_BOOLEAN))
            $rounds[] = $round;
        }
      }
    
      if (count($rounds) == 0) {
        return redirect('admin/report');
      }

      $scheduleParts = $this->tournamentHelper->getPartsCSV();
      $partsMap = [];
      foreach ($scheduleParts as $item) {
        $partsMap[mb_strtoupper($item->name, 'UTF-8')] = $item->part;
      }
    
      $normalize = function ($txt) {
        $txt = mb_strtoupper(trim($txt ?? ''));
        $txt = preg_replace('/\s+/', ' ', $txt);
        return $txt;
      };
    
      $personKey = function ($firstName, $lastName, $club = '') use ($normalize) {
        return $normalize($lastName.'|'.$firstName.'|'.$club);
      };
    
      $isEmptyPerson = function ($fn, $ln) {
        return trim($fn ?? '') == '' && trim($ln ?? '') == '';
      };
    
      $isSolo = function ($c) use ($normalize) {
        $fnA = $normalize($c->firstNameA ?? '');
        $lnA = $normalize($c->lastNameA ?? '');
    
        $fnB = $normalize($c->firstNameB ?? '');
        $lnB = $normalize($c->lastNameB ?? '');
    
        if ($fnB == '' || $lnB == '') // brak partnera
            return true;
    
        if ( $fnB == '*' || $lnB == '*' || trim($fnB.' '.$lnB) == '* *' ) // * *
          return true;
    
        
        if ($fnA == $fnB && $lnA == $lnB) // ta sama osoba wpisana dwa razy
          return true;
    
        return false;
      };
    
      $getPersonData = function ($entry, $personKeyStr) use ($normalize, $isSolo) {
        $keyA = $normalize(
          ($entry->lastNameA ?? '').'|'.($entry->firstNameA ?? '').'|'.($entry->club ?? '')
        );
    
        $keyB = $normalize(
          ($entry->lastNameB ?? '').'|'.($entry->firstNameB ?? '').'|'.($entry->club ?? '')
        );
    
        // osoba jako A
        if ($personKeyStr == $keyA) {
          return [
            'firstName' => $entry->firstNameA ?? '',
            'lastName'  => $entry->lastNameA ?? '',
            'club'      => $entry->club ?? '',
          ];
        }
    
        // osoba jako B
        if (!$isSolo($entry) && $personKeyStr == $keyB) {
          return [
            'firstName' => $entry->firstNameB ?? '',
            'lastName'  => $entry->lastNameB ?? '',
            'club'      => $entry->club ?? '',
          ];
        }
        return null;
      };
    
      // ======================================================
      // POBRANIE WSZYSTKICH STARTÓW
      // ======================================================
      $allEntries = [];
      foreach ($rounds as $index) {
        $round = $this->tournamentHelper->getBaseRound((int)$index);
        $round->description = $round->categoryName.' '.$round->className.' '.$round->styleName;
        $couples = $this->tournamentHelper->getCouples($round->baseRoundId);
    
        foreach ($couples as $c) { // pusty rekord (sam numer)
          if (
              $isEmptyPerson($c->firstNameA, $c->lastNameA) &&
              $isEmptyPerson($c->firstNameB, $c->lastNameB)
          )
            continue;
    
          $c->description  = $round->description;
          $c->categoryName = $round->categoryName;
          $c->className    = $round->className;
          $c->styleName    = $round->styleName;
    
          $allEntries[] = $c;
        }
      }
    
      // ======================================================
      // MAPA OSÓB -> STARTY
      // ======================================================
      $personsMap = [];
      foreach ($allEntries as $entry) {
    
          // partner A
          $keyA = $personKey(
            $entry->firstNameA,
            $entry->lastNameA,
            $entry->club
          );
    
          $personsMap[$keyA][] = $entry;
    
          // partner B
          if (!$isSolo($entry)) {
              $keyB = $personKey(
                $entry->firstNameB,
                $entry->lastNameB,
                $entry->club
              );
            $personsMap[$keyB][] = $entry;
          }
      }
      // ======================================================
      // DISPLAY KEY (SOLO / PARA)
      // ======================================================
      
      $displayKey = function ($e) use ($isSolo, $normalize) {
        // SOLO
        if ($isSolo($e)) {
            return 'SOLO_' . $normalize(
                ($e->lastNameA ?? '') . '|' .
                ($e->firstNameA ?? '')
            );
        }
        // PARA
        $a = $normalize(
            ($e->lastNameA ?? '') . '|' .
            ($e->firstNameA ?? '')
        );
      
        $b = $normalize(
            ($e->lastNameB ?? '') . '|' .
            ($e->firstNameB ?? '')
        );
      
        $arr = [$a, $b];
        //sort($arr);
        return 'PAIR_' . implode('_', $arr);
      };
    
      // ======================================================
      // WYKRYWANIE POWTÓRNYCH STARTÓW W INNYCH KLASACH/KATEGORIACH
      // ======================================================
      $conflicts = [];
      $PartsNo = [];    
      foreach ($personsMap as $personKeyStr => $entries) {
        // grupy bez stylu
        $groups = [];
        foreach ($entries as $entry) {
          $groups[] = $normalize(
            $entry->categoryName.' '.$entry->className
          );
        }
    
        $groups = array_unique($groups);
    
        // brak konfliktu
        if (count($groups) <= 1) {
          continue;
        }
    
        $data = null;
        // najpierw szukaj SOLO
        foreach ($entries as $entry) {
          if (!$isSolo($entry)) {
            continue;
          }
          $tmp = $getPersonData($entry, $personKeyStr);
          if ($tmp !== null) {
            $data = $tmp;
            break;
          }
        }
    
        if ($data === null) {
          foreach ($entries as $entry) {
            $tmp = $getPersonData($entry, $personKeyStr);
            if ($tmp !== null) {
              $data = $tmp;
              break;
            }
          }
        }
    
        if ($data === null) {
          continue;
        }
    
        // ==================================================
        // STARTY
        // ==================================================
    
        $items = [];
        $seenItems = [];
        
        foreach ($entries as $e) {
          $desc = trim($e->description ?? '');
          $num  = (string)($e->number ?? '');
        
          $roundId = $e->baseRoundId ?? $e->roundId ?? $e->idRound ?? $e->id ?? '';
        
          $normalizedDesc = mb_strtoupper($desc);
          $normalizedDesc = preg_replace('/-?\s*SOLO/i', '', $normalizedDesc);
          $normalizedDesc = preg_replace('/\s+/', ' ', $normalizedDesc);
        
          $key = implode('|', [ $roundId, $num, $normalizedDesc ]);
        
          if (isset($seenItems[$key])) {
              continue; // powtórzony
          }
        
          $seenItems[$key] = true;
        
          $items[] = ['description' => $desc,'number' => $num,'type' => $isSolo($e) ? 'SOLO' : 'PARA' ];
        }

        // zgrupuj 
        $groupKey = $displayKey($entries[0]);
        
        if( !isset($conflicts[$groupKey]) ) {
          if ($isSolo($entries[0])) // SOLO
            $label = trim( $data['lastName'].' '.$data['firstName'] );
          else { // PARA
            $label = trim( ($entries[0]->lastNameA ?? '').' '.($entries[0]->firstNameA ?? '') );
            $label .= ' / ';
            $label .= trim( ($entries[0]->lastNameB ?? '').' '.($entries[0]->firstNameB ?? '') );
          }
        
          $conflicts[$groupKey] = ['label' => $label, 'club' => $data['club'], 'entries' => [] ];
        }
        
        $existing = $conflicts[$groupKey]['entries'];
        $merged = [];
        
        $seen = [];
        
        foreach (array_merge($existing, $items) as $e) {
          $key = mb_strtoupper( $e['number'] . '|' . $e['description'], 'UTF-8' );
          if (isset($seen[$key])) {
              continue; // ❌ DUPLIKAT
          }
        
          $seen[$key] = true;
          $merged[] = $e;
        }
        //find part No
        foreach ($entries as $entry) {
          if( mb_strpos(mb_strtoupper($entry->styleName, 'UTF-8'), 'KOMB') !== false )
            $fullName = $entry->categoryName.' '.$entry->className . ' ' . 'Komb';
          else
            $fullName = $entry->categoryName.' '.$entry->className . ' ' . $entry->styleName;
          if(! in_array( $partsMap[mb_strtoupper($fullName, 'UTF-8')], $PartsNo, true)) 
            $PartsNo[] = $partsMap[mb_strtoupper($fullName, 'UTF-8')];
        }
        $conflicts[$groupKey]['entries'] = $merged;     
      }

      $PartsStr = '';

      //find part No
      if( count($PartsNo) > 1 ) {
        foreach ($PartsNo as $p){
          if( empty($PartsStr) ) 
            $PartsStr = 'w BLOKU '.$p;
          else
            $PartsStr .= ', '.$p;
        }        
      }
      if( count($PartsNo) == 1 )
        $PartsStr = 'w BLOKU '.$PartsNo[0];

      if (count($conflicts) == 0) {
        return redirect('admin/report')
          ->with(
            'conflict',
            'Brak konfliktów (różne klasy/kategorie) - ✔'
        );
      }
    
      // ======================================================
      // SORTOWANIE
      // ======================================================
    
      //uasort($merged, function ($a, $b) {
    
      //    $x = mb_strtoupper($a['lastName'].' '.$a['firstName']);
      //    $y = mb_strtoupper($b['lastName'].' '.$b['firstName']);
    
      //    return strcmp($x, $y);
      //});
    
      return view('admin.reportCouplesBr')
          ->with('couples', $conflicts)
          ->with('parts', $PartsStr);
    }

    public function reportListsRange()
    {
        $rounds = [];
        $baseRounds = request()->old('roundId');
        if ($baseRounds != null) {
            foreach ($baseRounds as $round) {
                if (filter_var(request()->old($round), FILTER_VALIDATE_BOOLEAN) == 1) {
                    $rounds[] = $round;
                }
            }
        }
        if (count($rounds) == 0) {
            return redirect('admin/report');
        }

        $Program = [];
        foreach ($rounds as $index) {
            $round = $this->tournamentHelper->getBaseRound(intval($index));
            if (mb_strpos(mb_strtoupper(trim($round->styleName), 'UTF-8'), 'KOMB') !== false) {
                $round->styleName = 'Komb';
            }
            if (mb_strpos(mb_strtoupper($round->className, 'UTF-8'), 'H.') !== false) {
                $round->className = 'H';
            }
            $round->description = $round->categoryName.' '.$round->className.' '.$round->styleName;
            $Program = Arr::add($Program, $round->baseRoundId, $round);
        }

        $scheduleParts = $this->tournamentHelper->getPartsCSV();
        $start = 1000;
        $finish = 1;
        foreach ($Program as $round) {
            $round->idx = 0;
            foreach ($scheduleParts as $index => $category) {
                if (mb_strpos(mb_strtoupper($round->description, 'UTF-8'), mb_strtoupper($category->name, 'UTF-8')) !== false) {
                    $round->positionW = $category->part;
                    $round->idx = $index;
                }
            }
            if (! $round->positionW) { // undefined link to O block
                $round->positionW = '0';
            }
            if ($round->startNo < $start) {
                $start = $round->startNo;
            }
            if ($round->endNo > $finish) {
                $finish = $round->endNo;
            }
        }
        if ($scheduleParts) {
            usort( $Program, fn($a, $b): int =>
                ($a->positionW <=> $b->positionW) ?: ($a->idx <=> $b->idx) );
        }

        $couples = $this->tournamentHelper->getCouplesCSV();
        // count no of couples for each category
        foreach ($Program as $category) {
            $category->baseNumberOfCouples = 0;
            foreach ($couples as $couple) {
                if (mb_strpos(mb_strtoupper($couple->roundId, 'UTF-8'), mb_strtoupper($category->description, 'UTF-8')) !== false) {
                    $category->baseNumberOfCouples += 1;
                }
            }
        }

        return view('admin.reportRanges')
            ->with('lists', $Program)
            ->with('start', $start)
            ->with('finish', $finish)
            ->with('eventId', $this->tournamentHelper->getEventId());
    }

    public function postRanges()
    {
      $range_start = is_numeric(request()->input('main_start_no')) ? (int) request()->input('main_start_no') : 1;
      $range_end   = is_numeric(request()->input('main_end_no')) ? (int) request()->input('main_end_no') : 200;
    
      $lack        = request()->input('lack_no');
      $blocks      = request()->input('blockId');
      $block_no    = request()->input('block_no');
      $roundIds    = request()->input('roundId');
      $start_no    = request()->input('start_no');
      $number_same = request()->input('agree');
      $free_places = is_numeric(request()->input('free_places')) ? (int) request()->input('free_places') : 0;
    
      $isGlobal = filter_var($number_same, FILTER_VALIDATE_BOOLEAN);
    
      // Numery niedozwolone
      $notAllowed = [];
      if( !empty($lack) ) {
        $notAllowed = array_map('intval', array_filter(array_map('trim', explode(',', $lack))));
      }
    
      // Startowe numery kategorii
      $startNoMap = [];
      foreach( $roundIds as $i => $rid ) {
        if( isset( $start_no[$i] ) && is_numeric( $start_no[$i] ) ) {
          $startNoMap[$rid] = (int) $start_no[$i];
        }
      }
    
      // Kategorie
      $Program = [];
      foreach( $roundIds as $roundId ) {
        $round = $this->tournamentHelper->getBaseRound((int) $roundId);
        if( mb_strpos( mb_strtoupper( trim($round->styleName), 'UTF-8' ), 'KOMB' ) !== false ) {
          $round->styleName = 'Komb';
        }
        $round->description = $round->categoryName . ' ' . $round->className . ' ' . $round->styleName;
        $round->startFrom   = $startNoMap[$roundId] ?? null;
        $round->nDancesW    = min($round->endNo, $range_end);
    
        $Program[] = $round;
      }
    
      // Przypisanie kategorii do bloków
      $scheduleParts = $this->tournamentHelper->getPartsCSV();
    
      foreach( $Program as $round ) {
        $round->positionW = '0';
    
        foreach( $scheduleParts as $category ) {
          if( mb_strpos( mb_strtoupper($round->description, 'UTF-8'), mb_strtoupper($category->name, 'UTF-8') ) !== false) {
            $round->positionW = $category->part;
            break;
          }
        }
      }
    
      // Lista par / solistów
      $lists = $this->tournamentHelper->getCouplesCSV();
    
      if( !$lists ) {
        Session::flash('status', 'error');
        return;
      }
    
      $couplesByRound = [];
      foreach( $lists as $couple ) {
        $key = mb_strtoupper( $couple->roundId, 'UTF-8' );
        $couplesByRound[$key][] = $couple;
      }
    
      /*
      * globalAssigned:
      * para => numer historyczny
      *
      * blockAssigned:
      * para => numer w bloku, gdy number_same == false
      *
      * freeReservedNumbers:
      * numery trwale zajęte przez free_places
      */
      $globalAssigned      = [];
      $blockAssigned       = [];
      $freeReservedNumbers = [];
    
      $pairKey = function ($c) {
        $a = (int) $c->plIdA;
        $b = (int) $c->plIdB;
    
        return $a < $b ? $a . '_' . $b : $b . '_' . $a;
      };
    
      $wrapAround = false;
      $cursor = $range_start;
    
      // Generator pomija lack_no oraz numery zajęte przez free_places
      /** @var array<int, bool> $freeReservedNumbers */
      $nextNumber = function () use (
        &$cursor,
        $range_start,
        $range_end,
        $notAllowed,
        &$freeReservedNumbers,
        &$wrapAround
      ) {
        $checked = 0;
        $maxChecks = $range_end - $range_start + 1;
    
        while( $checked < $maxChecks ) {
          if( $cursor > $range_end ) {
              $cursor = $range_start;
              $wrapAround = true;
          }
    
          $number = $cursor++;
          $checked++;
    
          if( in_array( $number, $notAllowed, true ) ) {
            continue;
          }
    
          if( isset( $freeReservedNumbers[$number] ) ) {
            continue;
          }
          return $number;
        }
        return null;
      };
    
      $debugLog = [];
    
      // ============================================================
      // BLOKI
      // ============================================================
      foreach( $blocks as $blockIndex => $block ) {
        $blockReservedNumbers = [];
    
        // Ręczny start bloku
        if( isset($block_no[$blockIndex]) && is_numeric($block_no[$blockIndex]) ) {
          $cursor = max((int) $block_no[$blockIndex], $range_start);
        }
    
        /*
        * NUMBER SAME:
        * najpierw sprawdzamy cały blok i rezerwujemy numery
        * par/solistów, którzy występowali wcześniej.
        */
        if( $isGlobal ) {
          foreach ($Program as $round) {
            if( $round->positionW != $block ) {
                continue;
            }
    
            $roundKey = mb_strtoupper( $round->description, 'UTF-8' );
            $roundCouples = $couplesByRound[$roundKey] ?? [];
    
            foreach( $roundCouples as $couple ) {
              $key = $pairKey( $couple );
    
              if( isset( $globalAssigned[$key] ) ) {
                $number = $globalAssigned[$key];
                $blockReservedNumbers[$number] = $key;
    
                $debugLog[] = [
                  'STEP'   => 'BLOCK_RESERVE_OLD_NUMBER',
                  'pair'   => $key,
                  'number' => $number,
                  'block'  => $block,
                ];
              }
            }
          }
        }
    
        // KATEGORIE W BLOKU
        foreach( $Program as $round ) {
          if( $round->positionW != $block ) {
            continue;
          }
    
          $roundKey = mb_strtoupper( $round->description, 'UTF-8' );
          $roundCouples = $couplesByRound[$roundKey] ?? [];
    
          // Start kategorii przesuwa tylko do przodu
          if( !empty( $round->startFrom ) ) {
            $cursor = max( $cursor, (int) $round->startFrom );
          }
    
          $categories = [];
          foreach( $roundCouples as $couple ) {
            $key = $pairKey( $couple );
            $debugLog[] = [
              'STEP'   => 'ENTRY',
              'pair'   => $key,
              'round'  => $round->description,
              'block'  => $block,
              'cursor' => $cursor,
            ];

            // Para ma już numer globalny
            if( $isGlobal && isset( $globalAssigned[$key] ) ) {
              $couple->number = $globalAssigned[$key];
              $categories[] = $couple;
    
              $debugLog[] = [
                'STEP'   => 'GLOBAL_USE_AGAIN',
                'pair'   => $key,
                'number' => $couple->number,
                'block'  => $block,
                'cursor' => $cursor,
              ];
              continue;
            }
    
            // Para ma już numer w tym bloku
            if( !$isGlobal && isset( $blockAssigned[$block][$key]) ) {
              $couple->number = $blockAssigned[$block][$key];
              $categories[] = $couple;
    
              $debugLog[] = [
                'STEP'   => 'BLOCK_USE_AGAIN',
                'pair'   => $key,
                'number' => $couple->number,
                'block'  => $block,
                'cursor' => $cursor,
              ];
              continue;
            }
    
            // Nowa para - szukamy wolnego numeru
            $number = null;
            $maxChecks = $range_end - $range_start + 1;
    
            for( $checked = 0; $checked < $maxChecks; $checked++ ) {
              $candidate = $nextNumber();
              if( $candidate === null ) {
                  break;
              }
              if( $candidate > $round->nDancesW ) {
                  continue;
              }
              if( isset( $blockReservedNumbers[$candidate] ) ) {
                  continue;
              }
              $number = $candidate;
              break;
            }
    
            if( $number === null ) {
              $debugLog[] = [
                  'ERROR' => 'NO_NUMBER',
                  'pair'  => $key,
                  'round' => $round->description,
                  'block' => $block,
              ];
              continue;
            }
    
            $couple->number = $number;
    
            if( $isGlobal ) {
              $globalAssigned[$key] = $number;
            } 
            else {
              $blockAssigned[$block][$key] = $number;
            }
    
            // Numer jest zajęty w aktualnym bloku
            $blockReservedNumbers[$number] = $key;
            $categories[] = $couple;
    
            $debugLog[] = [
              'STEP'   => 'ASSIGN',
              'pair'   => $key,
              'number' => $number,
              'block'  => $block,
              'cursor' => $cursor,
            ];
          }
    
          if( !empty( $categories) ) {
            $this->tournamentHelper->SaveCouples2CSV( $categories, $round );
          }
        }
    
        // ========================================================
        // FREE PLACES - RAZ PO CAŁYM BLOKU
        // ========================================================
        for( $i = 0; $i < $free_places; $i++ ) {
          $freeNumber = null;
          $maxChecks = $range_end - $range_start + 1;
    
          for( $checked = 0; $checked < $maxChecks; $checked++ ) {
            $candidate = $nextNumber();
    
            if( $candidate === null ) {
              break;
            }
    
            // Nie rezerwujemy numeru używanego w tym bloku
            if( isset( $blockReservedNumbers[$candidate] ) ) {
              continue;
            }
            $freeNumber = $candidate;
            break;
          }
    
          if( $freeNumber === null ) {
            $debugLog[] = [
                'ERROR' => 'NO_FREE_PLACE_NUMBER',
                'block' => $block,
            ];
            break;
          }
    
          // free_places jest trwale zajęty dla następnych bloków
          $freeReservedNumbers[$freeNumber] = true;
          $debugLog[] = [
            'STEP'   => 'FREE_PLACE_RESERVED',
            'number' => $freeNumber,
            'block'  => $block,
            'cursor' => $cursor,
          ];
        }
      }
    
      Log::info('STREAM_ALLOCATOR_DEBUG', $debugLog);
    
      if ($wrapAround) {
          return redirect('admin/report')
              ->with('conflict', 'Brak dostępnych numerów, część kategorii od początku numeracji!');
      }
    
      return redirect('admin/report')
          ->with('conflict', 'Przydział numerów prawidłowy.');
    }

    public function reportResults()
    {
        $rounds = [];
        $baseRounds = request()->old('roundId');

        $classToModify = Config::get('ptt.classModifyResult');
        $positionsRange = Config::get('ptt.PositionRange_3');
        $positionswithHonour = Config::get('ptt.PositionRange_1withHonour');

        foreach ($classToModify as $idx => $class) {
            $classToModify[$idx] = mb_strtoupper($class, 'UTF-8');
        }
        foreach ($positionsRange as $idx => $pos) {
            $positionsRange[$idx] = mb_strtoupper($pos, 'UTF-8');
        }
        foreach ($positionswithHonour as $idx => $honour) {
            $positionswithHonour[$idx] = mb_strtoupper($honour, 'UTF-8');
        }

        if ($baseRounds != null) {
            foreach ($baseRounds as $index) {
                if (filter_var(request()->old($index), FILTER_VALIDATE_BOOLEAN) == 1) {
                    $round = $this->tournamentHelper->getBaseRound(intval($index));
                    if (in_array(mb_strtoupper($round->className, 'UTF-8'), $classToModify)) {// only 'special' classes to modify
                        $rounds[] = $index;
                    }
                }
            }
        }
        if (count($rounds) == 0) {
            return redirect('admin/report');
        }

        $Couples = [];
        $Numbers = [];
        $couple = [];
        foreach ($rounds as $index) {
            $round = $this->tournamentHelper->getBaseRound(intval($index));
            if (mb_strpos(mb_strtoupper(trim($round->styleName), 'UTF-8'), 'KOMB') !== false) {
                $round->styleName = 'Kombinacja';
            }

            $name = $round->categoryName.' '.$round->className.' '.$round->styleName;
            $couple = $this->tournamentHelper->getCouples($round->baseRoundId);
            $manual = false;
            if (count($couple) == 0) {
                continue;
            }

            foreach ($couple as $index => $cpl) {
                $remove = false;
                if ($cpl->manualPosition == 0) {
                    $remove = true;
                } else { // modified manually
                    if (in_array(mb_strtoupper($round->className, 'UTF-8'), $positionswithHonour)) {
                        $cpl->manualPosition = ($cpl->manualPosition == 2 ? 'I' : 'I z wyróżnieniem');
                    } else {
                        $cpl->manualPosition = ($cpl->manualPosition == 4 ? 'IV' : ($cpl->manualPosition == 3 ? 'III' : ($cpl->manualPosition == 2 ? 'II' : 'I')));
                    }
                }
                if ($remove) {
                    unset($couple[$index]);
                }
            }
            usort($couple, function ($a, $b) {
                if ($a->manualPosition == $b->manualPosition) {
                    return  $a->number > $b->number;
                } else {
                    if ($a->manualPosition == 'I z wyróżnieniem') {
                        return 1;
                    } elseif ($b->manualPosition == 'I z wyróżnieniem') {
                        return -1;
                    }

                    return  $a->manualPosition < $b->manualPosition;
                }
            });
            $Couples[$name] = $couple;
            $Numbers[$name] = $round->baseNumberOfCouples;
        }

        return view('admin.reportResults')
            ->with('couples', $Couples)
            ->with('Numbers', $Numbers);
    }

    public function reportResultsShort()
    {
        $rounds = [];
        $baseRounds = request()->old('roundId');

        $classToModify = Config::get('ptt.classModifyResult');
        $positionsRange = Config::get('ptt.PositionRange_3');
        $positionswithHonour = Config::get('ptt.PositionRange_1withHonour');

        foreach ($classToModify as $idx => $class) {
            $classToModify[$idx] = mb_strtoupper($class, 'UTF-8');
        }
        foreach ($positionsRange as $idx => $pos) {
            $positionsRange[$idx] = mb_strtoupper($pos, 'UTF-8');
        }
        foreach ($positionswithHonour as $idx => $honour) {
            $positionswithHonour[$idx] = mb_strtoupper($honour, 'UTF-8');
        }

        if ($baseRounds != null) {
            foreach ($baseRounds as $index) {
                if (filter_var(request()->old($index), FILTER_VALIDATE_BOOLEAN) == 1) {
                    $round = $this->tournamentHelper->getBaseRound(intval($index));
                    if (in_array(mb_strtoupper($round->className, 'UTF-8'), $classToModify)) {// only 'special' classes to modify
                        $rounds[] = $index;
                    }
                }
            }
        }
        if (count($rounds) == 0) {
            return redirect('admin/report');
        }

        $Couples = [];
        $Numbers = [];
        $couple = [];
        foreach ($rounds as $index) {
            $round = $this->tournamentHelper->getBaseRound(intval($index));
            if (mb_strpos(mb_strtoupper(trim($round->styleName), 'UTF-8'), 'KOMB') !== false) {
                $round->styleName = 'Kombinacja';
            }
            $name = $round->categoryName.' '.$round->className.' '.$round->styleName;
            $couple = $this->tournamentHelper->getCouples($round->baseRoundId);
            $manual = false;
            if (count($couple) == 0) {
                continue;
            }

            foreach ($couple as $index => $cpl) {
                $remove = false;
                if ($cpl->manualPosition == 0) {
                    $remove = true;
                } else { // modified manually
                    if (in_array(mb_strtoupper($round->className, 'UTF-8'), $positionswithHonour)) {
                        $cpl->manualPosition = ($cpl->manualPosition == 2 ? 'I' : 'I z wyróżnieniem');
                    } else {
                        $cpl->manualPosition = ($cpl->manualPosition == 4 ? 'IV' : ($cpl->manualPosition == 3 ? 'III' : ($cpl->manualPosition == 2 ? 'II' : 'I')));
                    }
                }
                if ($remove) {
                    unset($couple[$index]);
                }
            }
            usort($couple, function ($a, $b) {
                if ($a->manualPosition == $b->manualPosition) {
                    return  $a->number > $b->number;
                } else {
                    if ($a->manualPosition == 'I z wyróżnieniem') {
                        return 1;
                    } elseif ($b->manualPosition == 'I z wyróżnieniem') {
                        return -1;
                    }

                    return  $a->manualPosition < $b->manualPosition;
                }
            });
            $idx = false;
            $complete = [];
            foreach ($couple as $position) {
                if ($idx != $position->manualPosition) {
                    $idx = $position->manualPosition;
                    $complete[$position->manualPosition] = $position->number;
                } else {
                    $complete[$position->manualPosition] = $complete[$position->manualPosition].', '.$position->number;
                }
            }
            $Couples[$name] = $complete;
            $Numbers[$name] = $round->baseNumberOfCouples;
            unset($complete);
        }

        return view('admin.reportResultsShort')
            ->with('couples', $Couples)
            ->with('Numbers', $Numbers);
    }

    public function reportTrainee()
    {
        $baseRounds = request()->old('roundId');
        $roundsFromDB = Round::where('closed', '=', 0)->get();

        $rounds = [];
        if ($baseRounds != null) {
            foreach ($baseRounds as $index) {
                if (filter_var(request()->old($index), FILTER_VALIDATE_BOOLEAN) == 1) {
                    $round = $this->tournamentHelper->getBaseRound(intval($index));
                    $round->description = $round->categoryName.' '.$round->className.' '.$round->styleName;
                    $rounds[] = $round;
                }
            }
        }
        if (count($rounds) == 0) {
            return redirect('admin/report');
        }

        $round2print = [];
        $danceNames = [];
        $couples = [];
        $couplesNo = [];
        $heatsFl = [];
        $print = false;
        $error = -1;
        for ($pos = 0; $pos < count($roundsFromDB); $pos++) {
            $round2print[$pos] = false;
            $danceNames[$pos] = false;
            $couples[$pos] = false;
            $heatsFl[$pos] = false;
            $couplesNo[$pos] = false;
            $votesNo[$pos] = false;
            if ($roundsFromDB != null && (count($roundsFromDB) > $pos)) {
                $found = false;
                foreach ($rounds as $round) {
                    if (mb_strpos($roundsFromDB[$pos]->description, $round->description) !== false) {
                        $found = true;
                    }
                }
                if ($found == true) {
                    $round2print[$pos] = $this->tournamentHelper->getRoundWithType($roundsFromDB[$pos]->description, $roundsFromDB[$pos]->type);
                    if ($round2print[$pos] !== false) {
                        $dance = $this->tournamentHelper->getDanceCouples($round2print[$pos]->roundId, $roundsFromDB[$pos]->dance, $error);
                        if ($dance !== false && count($dance->couples)) {
                            $danceNames[$pos] = $roundsFromDB[$pos]->dance;
                            $group_over18 = false;
                            $range = 16;
                            foreach ($dance->couples as $index => $group) {
                              asort($dance->couples[$index]);
                              $couplesNo[$pos] += count($dance->couples[$index]);
                              foreach ($group as $couple) {
                                if ($couple->number > 99)
                                  $range = 15;
                              }
                              if( count($dance->couples[$index]) > $range ) { // more than 15 couples in group
                                $group_over18 = true;
                              }
                            }
                            if( $group_over18 == true ) {
                              $new_dance = new Dance;
                              $add = 0;
                              if( count($dance->couples) == 1 ) {//no divived to heats, but divide on more lines to print
                                $starting  = count($dance->couples[0]);
                                $heats = intdiv( $starting,15 );
                                $rest = $starting % 15;
                                if( $rest > 2 )
                                  $heats++;
                                $one_heat = intdiv( $starting ,$heats );
                                $rest = $starting % $heats;
                                $groups = [];
                                for( $idx = 0; $idx < $heats; $idx++ )
                                  $groups[$idx] = ($idx < $rest) ? $one_heat+1 : $one_heat;
                                $group = 0;
                                for( $idx = 0; $idx < $starting; $idx++ ) {
                                  $new_dance->couples[$group][] = $dance->couples[0][$idx];
                                  if( count($new_dance->couples[$group]) == $groups[$group] ) //number of couples in line
                                    $group++;
                                }
                                $couples[$pos] = $new_dance->couples;
                                $heatsFl[$pos] = 0;
                              }
                              else if( count($dance->couples) > 1 ) {
                                foreach ($dance->couples as $index => $group) {
                                  if (count($dance->couples[$index]) > $range) {
                                      for ($idx = 0; $idx < $range; $idx++) {
                                          $new_dance->couples[$index][] = $group[$idx];
                                      }
                                      $add++;
                                      for ($idx = 0; $idx < count($dance->couples[$index]) - $range; $idx++) {
                                          $new_dance->couples['cd-'.$index][] = $group[$range + $idx];
                                      }
                                  } 
                                  else {
                                      $new_dance->couples[$index + $add] = $dance->couples[$index];
                                  }
                                }
                                $couples[$pos] = $new_dance->couples;
                                $heatsFl[$pos] = 2;
                              }
                            }
                            else{ // in one line without heats
                                $couples[$pos] = $dance->couples;
                                $heatsFl[$pos] = 0;
                                if( count($dance->couples) > 1 ) //more heats
                                  $heatsFl[$pos] = 1;
                            }
                            $print = true;
                        }
                    }
                }
            }
        }
        if ($print == false) {
            return redirect('admin/report');
        }
        return view('admin.reportTrainee')
            ->with('rounds', $round2print)
            ->with('danceNames', $danceNames)
            ->with('couples', $couples)
            ->with('heats', $heatsFl)
            ->with('couplesNo', $couplesNo);
    }

    public function postReport()
    {
        if (request()->has('rounds')) {
            return redirect('admin/reportRoundData')->withInput();
        } elseif (request()->has('couples')) {
            return redirect('admin/reportCouples')->withInput();
        } elseif (request()->has('lists')) {
            return redirect('admin/reportLists')->withInput();
        } elseif (request()->has('couplesBr')) {
            return redirect('admin/reportCouplesConflict')->withInput();
        } elseif (request()->has('ranges')) {
            return redirect('admin/reportListsRange')->withInput();
        } elseif (request()->has('clubs')) {
            return redirect('admin/reportClubs')->withInput();
        } elseif (request()->has('clubsOpen')) {
            return redirect('admin/reportOpenClubs')->withInput();
        } elseif (request()->has('results_f')) {
            return redirect('admin/reportResults')->withInput();
        } elseif (request()->has('results_s')) {
            return redirect('admin/reportResultsShort')->withInput();
        } elseif (request()->has('trainee')) {
            return redirect('admin/reportTrainee')->withInput();
        } else {
            return redirect('admin/generateReport')->withInput();
        }
    }

    public function showPanel()
    {
        $baseRounds = $this->tournamentHelper->getBaseRounds();
        $isManual = [];

        $scheduleParts = $this->tournamentHelper->getPartsCSV();
        foreach ($baseRounds as $round) {
            $round->idx = 0;
            foreach ($scheduleParts as $index => $category) {
                if (mb_strpos(mb_strtoupper($round->className, 'UTF-8'), 'H.') !== false) {
                    $round->className = 'H';
                }
                $name = $round->categoryName.' '.$round->className.' '.$round->styleName;
                if (mb_strpos(mb_strtoupper($name, 'UTF-8'), mb_strtoupper($category->name, 'UTF-8')) !== false) {
                    $round->positionW = $category->part;
                    $round->idx = $index;
                }
            }
            if (! $round->positionW) { // undefined link to O block
                $round->positionW = '0';
            }
        }
        if ($scheduleParts) {
            usort($baseRounds, fn($a, $b): int =>
                ($a->positionW <=> $b->positionW) ?: ($a->idx <=> $b->idx) );
        }

        return view('admin.panel')
            ->with('baseRounds', $baseRounds);
    }

    public function panelSet()
    {
    // tryb druku
      $printMode = request('print'); // 'V'/'H'/null
      $isPrint   = request()->has('print') || request()->boolean('autoprint');
  
      // 1) po redirect()->withInput() dane są w old()
      $rounds = old('selected');
  
      // 2) jeśli przyszło bez redirecta (np. POST bezpośrednio) – weź z request
      if( !is_array($rounds) || count($rounds) === 0 ) {
        $rounds = request()->input('selected', []);
      }
  
      // 3) jeśli to wydruk z panelTable – tam masz roundBaseId[]
      if( !is_array($rounds) || count($rounds) === 0 ) {
        $rounds = old('roundBaseId');
        if( !is_array($rounds) || count($rounds) === 0 ) {
          $rounds = request()->input('roundBaseId', []);
        }
      }
  
      // 4) fallback – sesja (np. druk w nowej karcie bez POST)
      if( !is_array($rounds) || count($rounds) === 0 ) {
        $rounds = session('panel_selected', []);
      }
  
      // normalizacja
      $rounds = is_array($rounds) ? array_values(array_filter($rounds, fn($v) => $v !== null && $v !== '')) : [];
  
      if( count($rounds) === 0 ) {
        if( $isPrint ) {
          return view('admin.panelTable')
              ->with('program', [])
              ->with('judges', [])
              ->with('judgelist', [])
              ->with('eventId', $this->tournamentHelper->getEventId())
              ->with('parts', 'BLOK - ')
              ->with('printMode', $printMode);
        }
        return redirect('admin/panel');
      }
  
      // ====== PROGRAM (kategorie/rundy) ======
      $scheduleParts = $this->tournamentHelper->getPartsCSV();
      $compressedProgram = $this->getCompressedProgram();
      $Program  = [];
      $PartsNo  = [];
      $PartsStr = 'BLOK - ';
  
      $mainJudge = false;
      foreach ($rounds as $index) {
        $round = $this->tournamentHelper->getBaseRound((int)$index);
        if( $mainJudge == false )
          $mainJudge = $this->tournamentHelper->getMainJudge($round->baseRoundId);
        if( mb_strpos( mb_strtoupper($round->className, 'UTF-8'), 'H.' ) !== false ) {
          $round->className = 'H';
        }
  
        // style normalizacja
        //$styleUpper = mb_strtoupper(trim($round->styleName), 'UTF-8');
        //if (mb_strpos($styleUpper, 'KOMB') !== false)   $round->styleName = 'Komb.';
        //if (mb_strpos($styleUpper, 'STAND') !== false)  $round->styleName = 'Standard';
        //if (mb_strpos($styleUpper, 'LATIN') !== false)  $round->styleName = 'Latin';
  
        $round->description = $round->categoryName.' '.$round->className.' '.$round->styleName;
        // część turnieju (BLOK - ...)
        foreach ($scheduleParts as $category) {
          if( mb_strpos(
              mb_strtoupper($round->description, 'UTF-8'),
              mb_strtoupper($category->name, 'UTF-8') ) !== false) {
                if (!in_array($category->part, $PartsNo, true)) {
                  $PartsNo[] = $category->part;
                  $PartsStr .= (count($PartsNo) === 1) ? $category->part : ', '.$category->part;
                }
          }
        }
        $round->judgesNo = $this->tournamentHelper->getJudgesNo($round->baseRoundId);
        // klucz = baseRoundId
        $Program = Arr::add($Program, $round->baseRoundId, $round);
      }
      
      // ====== SORTOWANIE KATEGORII WG PROGRAMU ======
      $normalize = function ($txt) {
        $txt = mb_strtoupper(trim($txt ?? ''), 'UTF-8');
        $txt = str_replace(['-', '–', '—'], ' ', $txt);
        $txt = preg_replace('/\s+/u', ' ', $txt);
        return trim($txt);
      };
      
      $normalizeStyle = function ($style) use ($normalize) {
        $style = $normalize($style);
        if( mb_strpos($style, 'KOMB') !== false ) {
          return 'KOMB';
        }
        return $style;
      };
      
      // Przygotowanie kluczy kategorii
      foreach( $Program as $round ) {
        $round->sortKey = $normalize(
          $round->categoryName.' '.$round->className.' '.$normalizeStyle($round->styleName)
        );
      }
      
      // Pierwsze wystąpienie kategorii w programie
      $programOrder = [];
      
      foreach( $compressedProgram as $idx => $item ) {
        if( empty($item->description) ) {
          continue;
        }
      
        $programDesc = $normalize($item->description);
        foreach( $Program as $round ) {
          if( isset($programOrder[$round->sortKey]) ) {
            continue;
          }
      
          if( mb_strpos($programDesc, $round->sortKey) !== false ) {
            $programOrder[$round->sortKey] = $idx;
          }
        }
      }
      
      // Sortowanie z zachowaniem kluczy baseRoundId
      // Kategorie nieznalezione w programie trafiają na koniec
      // w dotychczasowej kolejności.
      $originalOrder = array_flip(array_keys($Program));
      
      uasort($Program, function ($a, $b) use ($programOrder, $originalOrder) {
          $orderA = $programOrder[$a->sortKey] ?? PHP_INT_MAX;
          $orderB = $programOrder[$b->sortKey] ?? PHP_INT_MAX;
      
          $result = $orderA <=> $orderB;
      
          if ($result !== 0) {
              return $result;
          }
      
          return $originalOrder[$a->baseRoundId]
              <=> $originalOrder[$b->baseRoundId];
      });
      
      // mapa baseRoundId -> pozycja w tablicy (0..n-1) dla $judge->sign[$idx]
      $programKeys = array_keys($Program);               // np. [2,5,9,...]
      $roundPosMap = array_flip($programKeys);           // [2=>0, 5=>1, 9=>2...]
  
      // ====== SĘDZIOWIE ======
      $Judges = $this->tournamentHelper->getJudgesCSV();
  
      if (count($Judges) === 0) {
          if ($mainJudge) {
              $mainJudge->sign = '#';
              if (is_numeric($mainJudge->plId2)) {
                  $Judges = Arr::add($Judges, $mainJudge->plId2, $mainJudge);
              } elseif (is_numeric($mainJudge->plId)) {
                  $Judges = Arr::add($Judges, $mainJudge->plId, $mainJudge);
              } else {
                  $mainJudge->plId2 = $mainJudge->lastName.';'.$mainJudge->firstName.';'.$mainJudge->city.';'.$mainJudge->country;
                  $Judges = Arr::add($Judges, $mainJudge->plId2, $mainJudge);
              }
          }
          Session::flash('status', 'error');
      }
  
      $JudgesRound = $this->tournamentHelper->getJudges(0);
  
      foreach ($JudgesRound as $judgeDB) {
          $exists = false;
          foreach ($Judges as $judge) {
              if ($judgeDB->firstName == $judge->firstName && $judgeDB->lastName == $judge->lastName) {
                  $exists = true;
                  break;
              }
          }
          if (!$exists) {
              $new = new Judge;
              $new->plId      = $judgeDB->plId2;
              $new->firstName = $judgeDB->firstName;
              $new->lastName  = $judgeDB->lastName;
              $new->city      = $judgeDB->city;
              $new->country   = $judgeDB->country ?: 'Polska';
              $new->category  = $judgeDB->category;
              $new->sign      = $judgeDB->sign;
  
              if (!$new->plId) {
                  $new->plId = $new->lastName.';'.$new->firstName.';'.$new->city.';'.$new->country;
              }
              $Judges = Arr::add($Judges, $new->plId, $new);
          }
      }
  
      // lista do selecta “Sędzia główny”
      $JudgesList = [];
      if (count($Judges) > 0) {
          reset($Judges);
          if (current($Judges)->sign != '#') {
              $JudgesList = Arr::add($JudgesList, ' ', ' ');
          } else {
              $JudgesList = Arr::add(
                  $JudgesList,
                  current($Judges)->plId,
                  current($Judges)->lastName.' '.current($Judges)->firstName
              );
          }
      }
  
      // bazowe znaki z DB/CSV (domyślnie)
      foreach ($Judges as $judge) {
          $idx = 0;
          //if (!is_numeric($judge->sign) && is_numeric($judge->plId)) {
          if( !is_numeric($judge->sign) ) {
              $JudgesList = Arr::add($JudgesList, $judge->plId, $judge->lastName.' '.$judge->firstName);
          }
  
          foreach ($Program as $round) {
              $judge->sign[$idx] = $this->tournamentHelper->getBaseJudgeSign(
                  $judge->firstName,
                  $judge->lastName,
                  $round->baseRoundId
              );
              $idx++;
          }
      }
  
      $hasAnyAssignments = false;
      foreach ($Judges as $plId => $judge) {
          foreach ($programKeys as $baseRoundId) {
              $key = $baseRoundId . '-' . $plId;
              if (request()->has($key)) { $hasAnyAssignments = true; break 2; }
          }
      }
  
      if ($hasAnyAssignments) {
          foreach ($Judges as $plId => $judge) {
              foreach ($programKeys as $baseRoundId) {
                  $pos = $roundPosMap[$baseRoundId] ?? null;
                  if ($pos === null) continue;
  
                  $key = $baseRoundId . '-' . $plId;
                  $judge->sign[$pos] = request()->has($key) ? 'X' : ' ';
              }
          }
      }
  
      $JudgesList = Arr::add($JudgesList, '000000', 'Wprowadź: ');
  
      $JudgesBaza = $this->tournamentHelper->getJudgesDB();
      usort($JudgesBaza, function ($a, $b) {
          $c = strcmp($a->lastName, $b->lastName);
          return $c !== 0 ? $c : strcmp($a->firstName, $b->firstName);
      });
      return view('admin.panelTable')
          ->with('program', $Program)
          ->with('judges', $Judges)
          ->with('judgelist', $JudgesList)
          ->with('eventId', $this->tournamentHelper->getEventId())
          ->with('parts', $PartsStr)
          ->with('printMode', $printMode);
    }

    public function panelSave()
    {
      // Bezpieczne pobranie "old" – zamieniamy brak na [] i pilnujemy typów
      $roundsId    = request()->old('roundBaseId', []);
      $roundNames  = request()->old('roundName', []);
      $judgesId    = request()->old('judgeId', []);
      $judgesNo    = request()->old('judgeNo', []);
      $judgeNames  = request()->old('judgeName', []);
  
      $judgeMainId    = request()->old('MainJudge');
      $judgeMainLast  = request()->old('main_judge_l');
      $judgeMainFirst = request()->old('main_judge_f');
      $judgeMainCity  = request()->old('main_judge_c');
  
      // Upewnij się, że mamy tablice (a nie stringi/null)
      $roundsId   = is_array($roundsId)   ? $roundsId   : ($roundsId   !== null ? [$roundsId]   : []);
      $roundNames = is_array($roundNames) ? $roundNames : ($roundNames !== null ? [$roundNames] : []);
      $judgesId   = is_array($judgesId)   ? $judgesId   : ($judgesId   !== null ? [$judgesId]   : []);
      $judgesNo   = is_array($judgesNo)   ? $judgesNo   : ($judgesNo   !== null ? [$judgesNo]   : []);
  
      $scheduleParts = $this->tournamentHelper->getPartsCSV(); // może być array/Collection/null
  
      $count = count($roundsId);
      for ($i = 0; $i < $count; $i++) {
        $judge_set = [];
        $scr_set   = [];
  
        // Sędzia główny
        if (!empty($judgeMainId) && $judgeMainId !== '000000') {
              $judge_set[] = $judgeMainId;
        } elseif (!empty($judgeMainLast) && !empty($judgeMainFirst)) {
              $judge_set[] = $judgeMainLast.';'.$judgeMainFirst.';'.($judgeMainCity ?? '').';';
        } else {
              // fallback: pierwszy z listy sędziów, jeśli istnieje
              if (!empty($judgesId)) {
                  $judge_set[] = $judgesId[0];
              }
        }
        // Wybrani sędziowie dla tej rundy
        if (!empty($judgesId)) {
              foreach ($judgesId as $id) {
                  $checked = filter_var(request()->old($roundsId[$i].'-'.$id), FILTER_VALIDATE_BOOLEAN);
                  if ($checked) {
                    $judge_set[] = $id;
                  }
              }
        }
        if (count($judge_set) > 1) {
              $part = '';
              if (!empty($scheduleParts)) {
                  foreach ($scheduleParts as $category) {
                    // upewnij się, że $category->name istnieje
                    $catName = isset($category->name) ? $category->name : '';
                    if ($catName !== '' &&
                          mb_strpos(mb_strtoupper($roundNames[$i] ?? '', 'UTF-8'), mb_strtoupper($catName, 'UTF-8') ) !== false) {
                          $part = $category->part ?? '';
                    }
                  }
              }
              // judgesNo dla i-tej rundy – domyślnie '7', jeśli brak
              $judgesNoForRound = $judgesNo[$i] ?? '7';
              $this->tournamentHelper->SaveJudge2CSV(
                  $roundNames[$i] ?? '',
                  $part,
                  $judge_set,
                  $judgesNoForRound
              );
        }
        unset($judge_set, $scr_set);
      }
      session()->forget('panel_selected');
      return redirect('admin/panel')->with('status', 'success');
    }

    public function autocomplete()
    {
        $term = request()->input('term');
        $results = [];
        $JudgesDB = [];
        $JudgesDB = $this->tournamentHelper->getJudgesDB();
        usort($JudgesDB, fn($a, $b): int =>
            ($a->lastName <=> $b->lastName)
            ?: ($a->firstName <=> $b->firstName)
        );
        foreach ($JudgesDB as $judge) {
            if ((strpos(strtolower($judge->lastName[0]), strtolower($term[0])) !== false)) {
                $results[] = ['id' => $judge->plId, 'value' => $judge->lastName.', '.$judge->firstName.', '.$judge->city.', '.$judge->plId];
            }
        }
        return response()->json($results);
    }

  public function postPanel()
  {
      $selected = request()->input('selected');
      $roundBaseIds = request()->input('roundBaseId');

      if( request()->has('back') ) {
          return redirect('admin/panel');
      }

      if( is_array($selected) && count($selected) ) {
          session(['panel_selected' => $selected]);
      } elseif (is_array($roundBaseIds) && count($roundBaseIds)) {
          session(['panel_selected' => $roundBaseIds]);
      }

      if( request()->has('zestaw') ) {
          return redirect('admin/panelSet')->withInput();
      }
      if( request()->has('save') ) {
          return redirect('admin/panelSave')->withInput();
      }

      return redirect('admin/panelSet')->withInput();
  }

}
