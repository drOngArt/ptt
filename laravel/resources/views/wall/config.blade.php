@extends('wall.master')

@section('title')
  WALL - Konfiguracja
@stop

@php
  // aktualny wybór (z URL)
  $cs = (string) request()->input('colorSet', '3');
  $df = (string) request()->input('divideFactor', '40'); // % lewego panelu

  // Nazwy zestawów (bez cyferek w UI)
  $colorSetLabels = [
    '1' => 'Czarno-biały',
    '2' => 'Biało-czarny',
    '3' => 'Żółto-niebieski',
    '4' => 'Złoto-burgund',
    '5' => 'ZW Arial',
  ];

  // Szerokości (Twoje wartości) – pokazujemy ładny opis
  // Jeśli $divideFactor masz z kontrolera jako np. ['35'=>'35', '40'=>'40'...]
  // to i tak wyświetlimy jako "35% / 65%".
  $widthOptions = [];
  foreach(($divideFactor ?? []) as $k => $v){
    $key = (string) $k;
    if (!is_numeric($key)) $key = (string) $v;
    if (is_numeric($key)) {
      $left = (int) $key;
      $right = 100 - $left;
      $widthOptions[(string)$left] = "{$left}% / {$right}%";
    }
  }
  if (empty($widthOptions)) {
    // fallback gdyby lista przyszła pusta
    $widthOptions = [
      '35' => '35% / 65%',
      '40' => '40% / 60%',
      '45' => '45% / 55%',
      '50' => '50% / 50%',
    ];
  }
@endphp

@section('content')
<div class="container-fluid px-3 py-3 wall-config">

  <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
    <div>
      <h1 class="h3 mb-1">Aktualna konfiguracja</h1>
      <div class="text-muted">Wybierz kolory i podział paneli. Podgląd zmienia się od razu.</div>
    </div>

    {{-- FORM: wysyłamy dopiero po kliknięciu Zatwierdź --}}
    {!! html()->form('GET', route('wall.board', ['token' => $token]))
          ->id('wallConfigForm')
          ->class('d-flex flex-wrap align-items-end gap-2')
          ->open() !!}

      {{-- trzymamy wartości w hiddenach (żeby dropdown buttony wyglądały jak w Twojej appce) --}}
      {!! html()->hidden('colorSet', $cs)->id('colorSetHidden') !!}
      {!! html()->hidden('divideFactor', $df)->id('divideFactorHidden') !!}

      {{-- Dropdown: Kolory --}}
      <div class="dropdown">
        <button class="btn btn-deep-orange button-menu dropdown-toggle"
                type="button"
                data-bs-toggle="dropdown"
                aria-expanded="false"
                id="btnColors">
          Kolory: <span class="ms-1" id="labelColors">{{ $colorSetLabels[$cs] ?? '—' }}</span>
        </button>
        <ul class="dropdown-menu">
          @foreach($colorSetLabels as $val => $label)
            <li>
              <a class="dropdown-item js-color" href="#"
                 data-value="{{ $val }}"
                 data-label="{{ $label }}">
                {{ $label }}
              </a>
            </li>
          @endforeach
        </ul>
      </div>

      {{-- Dropdown: Szerokość --}}
      <div class="dropdown">
        <button class="btn btn-indigo button-menu dropdown-toggle"
                type="button"
                data-bs-toggle="dropdown"
                aria-expanded="false"
                id="btnWidth">
          Podział: <span class="ms-1" id="labelWidth">{{ $widthOptions[$df] ?? ($df.'% / '.(100-(int)$df).'%') }}</span>
        </button>
        <ul class="dropdown-menu">
          @foreach($widthOptions as $val => $label)
            <li>
              <a class="dropdown-item js-width" href="#"
                 data-value="{{ $val }}"
                 data-label="{{ $label }}">
                {{ $label }}
              </a>
            </li>
          @endforeach
        </ul>
      </div>

      {{-- Zatwierdź --}}
      <button type="submit" class="btn btn-primary button-menu">
        Zatwierdź
      </button>

    {!! html()->form()->close() !!}
  </div>

  {{-- PODGLĄD WALLA --}}
  <div class="mt-3 theme-{{ $cs }}"
      id="wallPreviewTheme"
      style="--wall-left: {{ is_numeric($df) ? $df.'%' : '40%' }};">
  
    <div class="wall-layout wall-layout-preview">
  
      {{-- LEWY PANEL --}}
      <aside class="wall-left">
  
        <h1 class="mb-2">PROGRAM TURNIEJU</h1>
  
        <h3 class="mb-3">
          <i class="fa fa-clock-o me-1"></i> 14:30
          <i class="fa fa-flag-checkered ms-2"></i> Koniec: ~ 16:45
        </h3>
  
        <div class="wall-schedule">
          <div class="table-responsive">
  
            <table class="table mb-0 wall-schedule-table">
  
              {{-- PUNKT 1 – połączone kategorie --}}
              <tbody class="wall-program-point point-odd">
  
                <tr>
                  <td class="wall-schedule-lp" rowspan="2">
                    <span class="lp-ball">
                      <span>1</span>
                    </span>
                  </td>
  
                  <td class="wall-schedule-desc">
                    <span class="desc-text">
                      Finał SENIOR 1 F Standard
                    </span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <button class="btn-deep-orange badge" type="button">
                      WA
                      <span class="fa fa-spinner fa-pulse ms-1"></span>
                    </button>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">WW</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">Q</span>
                  </td>
  
                  <td></td>
                </tr>
  
                <tr>
                  <td class="wall-schedule-desc">
                    <span class="desc-text">
                      Finał SENIOR 3 E Standard
                    </span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <button class="btn-deep-orange badge" type="button">
                      WA
                      <span class="fa fa-spinner fa-pulse ms-1"></span>
                    </button>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">T</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">WW</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">Q</span>
                  </td>
                </tr>
  
              </tbody>
  
              {{-- PUNKT 2 – pojedyncza kategoria --}}
              <tbody class="wall-program-point point-even">
  
                <tr>
                  <td class="wall-schedule-lp">
                    <span class="lp-ball">
                      <span>2</span>
                    </span>
                  </td>
  
                  <td class="wall-schedule-desc">
                    <span class="desc-text">
                      1/2 Finału 12-13 E Standard
                    </span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">WA</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">T</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">WW</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">Q</span>
                  </td>
                </tr>
  
              </tbody>
  
              {{-- PUNKT 3 – przerwa --}}
              <tbody class="wall-program-point point-odd">
                <tr>
                  <td class="wall-schedule-lp"></td>
                  <td colspan="5">
                    <span class="desc-text">
                      PRZERWA TECHNICZNA
                    </span>
                  </td>
                </tr>
              </tbody>
  
              {{-- PUNKT 4 --}}
              <tbody class="wall-program-point point-even">
                <tr>
                  <td class="wall-schedule-lp">
                    <span class="lp-ball">
                      <span>4</span>
                    </span>
                  </td>
  
                  <td class="wall-schedule-desc">
                    <span class="desc-text">
                      Finał 14-15 D Latin
                    </span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">S</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">CH</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">R</span>
                  </td>
  
                  <td class="wall-schedule-dance">
                    <span class="class_next">J</span>
                  </td>
                </tr>
              </tbody>
  
            </table>
  
          </div>
        </div>
  
      </aside>
  
      {{-- PRAWY PANEL --}}
      <main class="wall-right">
  
        {{-- PUNKT 1 – dwie połączone kategorie --}}
        <div class="wall-right-point point-odd">
  
          <h2 class="w_page-header mb-1">
            <span class="lp-box fs-5">1</span>
            Finał SENIOR 1 F Standard
            (<i class="fa fa-female"></i><i class="fa fa-male"></i> 6)
          </h2>
  
          <h4 class="w_page-header-dance mb-1 pe-5">
            &nbsp;WA WW Q&nbsp;
          </h4>
  
          <table class="table mb-1 couples-table">
            <tbody>
              <tr>
                <td class="couples-col-label">
                  <div class="table-couples-main">
                    Numery:
                  </div>
                </td>
  
                <td class="couples-col-numbers">
                  <div class="table-couples-main">
                    31, 32, 34, 36, 41, 44
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
  
          <h2 class="w_page-header mb-1">
            <span class="lp-box fs-5">1</span>
            Finał SENIOR 3 E Standard
            (<i class="fa fa-female"></i><i class="fa fa-male"></i> 6)
          </h2>
  
          <h4 class="w_page-header-dance mb-1 pe-5">
            &nbsp;WA T WW Q&nbsp;
          </h4>
  
          <table class="table mb-1 couples-table">
            <tbody>
              <tr>
                <td class="couples-col-label">
                  <div class="table-couples-main">
                    Numery:
                  </div>
                </td>
  
                <td class="couples-col-numbers">
                  <div class="table-couples-main">
                    51, 53, 56, 58, 61, 64
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
  
        </div>
  
        {{-- PUNKT 2 – kolejna kategoria --}}
        <div class="wall-right-point point-even">
  
          <h2 class="w_page-header mb-1">
            <span class="lp-box fs-5">2</span>
            1/2 Finału 12-13 E Standard
            (<i class="fa fa-female"></i><i class="fa fa-male"></i> 12)
          </h2>
  
          <h4 class="w_page-header-dance mb-1 pe-5">
            &nbsp;WA T WW Q&nbsp;
          </h4>
  
          <table class="table mb-1 couples-table">
            <tbody>
  
              <tr>
                <td class="couples-col-label">
                  <div class="table-couples-main">
                    Grupa&nbsp;stała&nbsp;1
                  </div>
                </td>
  
                <td class="couples-col-numbers">
                  <div class="table-couples-main">
                    71, 72, 74, 76, 81, 84
                  </div>
                </td>
              </tr>
  
              <tr>
                <td class="couples-col-label">
                  <div class="table-couples-main">
                    Grupa&nbsp;stała&nbsp;2
                  </div>
                </td>
  
                <td class="couples-col-numbers">
                  <div class="table-couples-main">
                    73, 75, 77, 78, 82, 85
                  </div>
                </td>
              </tr>
  
            </tbody>
          </table>
  
        </div>
  
      </main>
  
    </div>
  </div>

</div>
@stop

@section('customScripts')
<script>
  (function () {
    const preview = document.getElementById('wallPreviewTheme');

    const colorHidden  = document.getElementById('colorSetHidden');
    const widthHidden  = document.getElementById('divideFactorHidden');

    const labelColors = document.getElementById('labelColors');
    const labelWidth  = document.getElementById('labelWidth');

    function setTheme(cs){
      // usuń stare theme-X
      preview.className = preview.className.replace(/\btheme-\d+\b/g, '').trim();
      preview.classList.add('theme-' + cs);
    }

    function setWidth(df){
      preview.style.setProperty('--wall-left', df + '%');
    }

    // Kolory (dropdown click)
    document.querySelectorAll('.js-color').forEach(a => {
      a.addEventListener('click', function(e){
        e.preventDefault();
        const val = this.getAttribute('data-value');
        const lab = this.getAttribute('data-label');

        colorHidden.value = val;
        labelColors.textContent = lab;
        setTheme(val);
      });
    });

    // Szerokość (dropdown click)
    document.querySelectorAll('.js-width').forEach(a => {
      a.addEventListener('click', function(e){
        e.preventDefault();
        const val = this.getAttribute('data-value');
        const lab = this.getAttribute('data-label');

        widthHidden.value = val;
        labelWidth.textContent = lab;
        setWidth(val);
      });
    });

    // start: ustaw podgląd zgodnie z URL
    setTheme(colorHidden.value || '3');
    const df = widthHidden.value || '36';
    if (!isNaN(parseInt(df, 10))) setWidth(parseInt(df, 10));
  })();
</script>
@stop
