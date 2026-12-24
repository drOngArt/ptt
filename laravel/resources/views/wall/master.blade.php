<!DOCTYPE html>
<html lang="pl">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="program">
  <meta name="author" content="Ar2r.D">

  <title>@yield('title')</title>

  <link href="{{ asset('css/bootstrap.min.css') }}" rel="stylesheet">
  <link href="{{ asset('css/font-awesome.min.css') }}" rel="stylesheet">
  <link href="{{ asset('css/sb-wall.css') }}" rel="stylesheet">

  <script src="{{ asset('js/jquery-3.7.1.min.js') }}"></script>
  <script src="{{ asset('js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('js/bootbox.min.js') }}"></script>
  <script src="{{ asset('js/jquery-ui.min.js') }}"></script>
  <script src="{{ asset('js/wallCss.js') }}"></script>
  <script>
    if ('scrollRestoration' in history) {
      history.scrollRestoration = 'manual';
    }
  </script>
</head>

@php
  $headerFile = 'images/wall-header.png';
  $hasWallHeader = is_file(public_path($headerFile))
                || is_file(base_path('../'.$headerFile));
@endphp

<body class="wall-body {{ $hasWallHeader ? 'wall-has-header' : '' }}">
  <div id="wrapper">

    {{-- Nagłówek turnieju --}}
    @if($hasWallHeader)
      <div class="wall-header-image">
        <a href="{{ $baseURI }}/{{ $wallPrefix }}">
          <img src="{{ asset($headerFile) }}" alt="{{ $tournamentName }}">
        </a>
      </div>
    @else
      <nav class="navbar navbar-expand navbar-dark bg-dark fixed-top">
        <div class="container-fluid">
          <a class="navbar-brand" href="{{ $baseURI }}/{{ $wallPrefix }}">
            <b>{{ $tournamentName }}</b>
          </a>
        </div>
      </nav>
    @endif

    <main class="container-fluid wall-content">
      @yield('content')
    </main>

    @yield('customScripts')
  </div>

  @yield('additionalResources')
</body>
</html>