<?php
include 'dbconnect.php';
date_default_timezone_set("Asia/Manila");

$todaydate = date("Y-m-d");

// DAILY RESET NG DEFAULT OPEN PLAY SESSIONS PARA PANIBAGONG BATCH KINABUKASAN
$chk_past_op = sqlsrv_query($connect, "select play_id from open_plays where play_date < '$todaydate'");
$has_past_op = false;
while ($pop = sqlsrv_fetch_array($chk_past_op)) {
    $has_past_op = true;
    $old_pid = $pop['play_id'];
    sqlsrv_query($connect, "delete from open_play_joiners where play_id = '$old_pid'");
}
if ($has_past_op) {
    sqlsrv_query($connect, "update open_plays set play_date = '$todaydate' where play_date < '$todaydate'");
}

// 0. SAVE INQUIRY GALING SA HOMEPAGE AT DIRETSO BALIK SA PICKLEDIN.HTML
if (isset($_POST['send_inquiry'])) {
    $sname = $_POST['name'];
    $semail = $_POST['email'];
    $smsg = $_POST['message'];

    $sqlinq = "insert into inquiries (sender_name, sender_email, message) values ('$sname', '$semail', '$smsg')";
    sqlsrv_query($connect, $sqlinq);

    header("Location: pickledin.html");
    exit();
}

// ADMIN LOGIN CHECK
if (isset($_POST['login_admin'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $sql = "select * from admins where email = '$email' and password = '$password'";
    $result = sqlsrv_query($connect, $sql);
    $row = sqlsrv_fetch_array($result);

    if ($row) {
        $_SESSION['admin_id'] = $row['admin_id'];
        $_SESSION['admin_name'] = $row['admin_name'];
        header("Location: adboard.php");
        exit();
    } else {
        echo "<script>alert('Invalid Admin email or password!'); window.location.href='pickledin.html';</script>";
        exit();
    }
}

if (!isset($_SESSION['admin_id'])) {
    echo "<script>alert('Please login as Admin first.'); window.location.href='pickledin.html';</script>";
    exit();
}

// 1. ADD NEW COURT
if (isset($_POST['add_court'])) {
    $city = $_POST['city'];
    $cname = $_POST['court_name'];
    $addr = $_POST['address'];
    $amen = $_POST['amenities'];
    $rate = $_POST['hourly_rate'];

    $imgpath = "https://pickleballcourtexperts.com/wp-content/uploads/picklball-size-court.jpg";

    if (isset($_FILES['court_image']) && $_FILES['court_image']['name'] != "") {
        $destination = "uploads/";
        $filename = basename($_FILES['court_image']['name']);
        $targetfilepath = $destination . $filename;
        $allowfile = array('jpg', 'png', 'jpeg', 'gif');
        $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

        if (in_array(strtolower($filetype), $allowfile)) {
            if (move_uploaded_file($_FILES['court_image']['tmp_name'], $targetfilepath)) {
                $imgpath = $targetfilepath;
            }
        }
    }

    $sqladd = "insert into courts (city, court_name, address, amenities, hourly_rate, image_url)
               values ('$city', '$cname', '$addr', '$amen', '$rate', '$imgpath')";
    sqlsrv_query($connect, $sqladd);
    $_SESSION['admin_flash'] = '<div class="alert alert-success fw-bold">New court added!</div>';
    header("Location: adboard.php");
    exit();
}

// 1B. EDIT COURT DETAILS
if (isset($_POST['edit_court'])) {
    $ecid = $_POST['court_id'];
    $ecname = $_POST['court_name'];
    $ecaddr = $_POST['address'];
    $ecrate = $_POST['hourly_rate'];

    sqlsrv_query($connect, "update courts set court_name = '$ecname', address = '$ecaddr', hourly_rate = '$ecrate' where court_id = '$ecid'");
    $_SESSION['admin_flash'] = '<div class="alert alert-success fw-bold">Court details updated!</div>';
    header("Location: adboard.php");
    exit();
}

// 2. CANCEL / REOPEN BOOKING SLOT
if (isset($_POST['reopen_slot'])) {
    $bid = $_POST['booking_id'];
    sqlsrv_query($connect, "delete from bookings where booking_id = '$bid'");
    $_SESSION['admin_flash'] = '<div class="alert alert-info fw-bold">Reservation cancelled and slot is now OPEN again!</div>';
    header("Location: adboard.php");
    exit();
}

// 3. CREATE OPEN PLAY
if (isset($_POST['create_open_play'])) {
    $venue = $_POST['venue_name'];
    $title = $_POST['title'];
    $pdate = $_POST['play_date'];
    $trange = $_POST['time_range'];
    $rate = $_POST['rate'];

    $sqlplay = "insert into open_plays (venue_name, title, play_date, time_range, rate)
                values ('$venue', '$title', '$pdate', '$trange', '$rate')";
    sqlsrv_query($connect, $sqlplay);
    $_SESSION['admin_flash'] = '<div class="alert alert-success fw-bold">Open Play session created!</div>';
    header("Location: adboard.php");
    exit();
}

// 4. DELETE OPEN PLAY
if (isset($_POST['delete_open_play'])) {
    $delplayid = $_POST['play_id'];
    sqlsrv_query($connect, "delete from open_play_joiners where play_id = '$delplayid'");
    sqlsrv_query($connect, "delete from open_plays where play_id = '$delplayid'");
    $_SESSION['admin_flash'] = '<div class="alert alert-danger fw-bold">Open Play session deleted!</div>';
    header("Location: adboard.php");
    exit();
}

// 5. DELETE INQUIRY
if (isset($_POST['delete_inquiry'])) {
    $delinqid = $_POST['inquiry_id'];
    sqlsrv_query($connect, "delete from inquiries where inquiry_id = '$delinqid'");
    $_SESSION['admin_flash'] = '<div class="alert alert-info fw-bold">Inquiry removed.</div>';
    header("Location: adboard.php");
    exit();
}

// ONE-TIME FLASH MESSAGE
$adminalert = "";
if (isset($_SESSION['admin_flash'])) {
    $adminalert = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
}

// LIVE STATS MULA SA SQL
$cntbook = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(booking_id) as total from bookings"))['total'];
$cntactivebook = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(booking_id) as total from bookings where booking_date >= '$todaydate'"))['total'];
$cnthistbook = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(booking_id) as total from bookings where booking_date < '$todaydate'"))['total'];
$cntcourt = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(court_id) as total from courts"))['total'];
$cntplayer = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(player_id) as total from players"))['total'];
$cntplay = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(play_id) as total from open_plays"))['total'];
$cntinq = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(inquiry_id) as total from inquiries"))['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PickledIn | Admin Operations</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
  <style>
    body, p, span, div, td, th, input, select, textarea, button, a, label, small {
      font-family: 'Century Gothic', 'Trebuchet MS', sans-serif !important;
    }

    h1, h2, h3, h4, h5, h6, .modal-title, .card-title {
      font-family: 'Palatino Linotype', 'Book Antiqua', 'Georgia', serif !important;
      letter-spacing: 0.6px;
    }

    .navbar-brand, .navbar-brand span {
      font-family: 'Garamond', 'Baskerville', 'Palatino Linotype', serif !important;
      font-size: 1.85rem !important;
      letter-spacing: 4px;
      font-weight: 700 !important;
    }

    /* DEEP NAVY & SAPPHIRE COLOR SCHEME */
    body {
      background-image: linear-gradient(180deg, rgba(11, 17, 32, 0.94) 0%, rgba(15, 23, 42, 0.97) 100%),
                        url('https://pickleballcourtexperts.com/wp-content/uploads/picklball-size-court.jpg');
      background-size: cover;
      background-position: center;
      background-attachment: fixed;
      color: #F8FAFC;
      min-height: 100vh;
    }
    .bg-navy { background-color: #0F172A !important; }
    .bg-slate-navy { background-color: #1E293B !important; }
    .bg-royal { background-color: #2563EB !important; }

    /* DISTINCT EDITORIAL COMMAND HEADER */
    .admin-command-banner {
      background-image: linear-gradient(135deg, rgba(15, 23, 42, 0.92) 0%, rgba(30, 58, 138, 0.85) 55%, rgba(3, 105, 161, 0.80) 100%),
                        url('https://pickleballcourtexperts.com/wp-content/uploads/picklball-size-court.jpg');
      background-size: cover;
      background-position: center;
      color: #FFFFFF;
    }

    .command-title {
      font-size: clamp(2.4rem, 4.5vw, 3.6rem);
      letter-spacing: 3px;
      line-height: 1.1;
    }

    .telemetry-strip {
      background-color: #090D16;
      border-radius: 12px;
      padding: 14px 24px;
      display: inline-flex;
      flex-wrap: wrap;
      justify-content: center;
      align-items: center;
      gap: 24px;
    }

    .telemetry-divider {
      width: 1px;
      height: 28px;
      background-color: #334155;
    }

    .btn-royal {
      background-color: #2563EB !important;
      border-color: #2563EB !important;
      color: #ffffff !important;
      font-weight: bold;
      letter-spacing: 1px;
      border-radius: 8px;
    }
    .btn-royal:hover {
      background-color: #1D4ED8 !important;
    }

    .btn-sky {
      background-color: #0EA5E9 !important;
      border-color: #0EA5E9 !important;
      color: #0F172A !important;
      font-weight: bold;
      letter-spacing: 1px;
      border-radius: 8px;
    }
    .btn-sky:hover {
      background-color: #38BDF8 !important;
    }

    /* LEFT STACKED SIDEBAR NAVIGATION (BORDERLESS & CENTERED TEXT) */
    .side-nav-wrap {
      position: sticky;
      top: 84px;
    }
    .side-nav-wrap .nav-pills .nav-link {
      color: #CBD5E1;
      font-weight: bold;
      background-color: #1E293B;
      letter-spacing: 1px;
      border-radius: 10px;
      text-align: center;
      padding: 14px 12px;
      font-size: 0.8rem;
      white-space: nowrap;
    }
    .side-nav-wrap .nav-pills .nav-link:hover:not(.active) {
      background-color: #283548;
      color: #FFFFFF;
    }
    .side-nav-wrap .nav-pills .nav-link.active {
      background-color: #0EA5E9 !important;
      color: #0F172A !important;
      font-weight: bold;
    }

    /* CLEAN DARK TABLES */
    .table-dark-custom {
      color: #F1F5F9;
      margin-bottom: 0;
    }
    .table-dark-custom thead {
      background-color: #090D16;
      color: #38BDF8;
      border-bottom: 1px solid #334155;
    }
    .table-dark-custom tbody tr {
      border-color: #334155;
    }
    .table-dark-custom tbody tr:hover {
      background-color: #1E293B;
      color: #FFFFFF;
    }

    /* OPEN PLAY & INQUIRY CARDS */
    .admin-item-card {
      background-color: #1E293B;
      border: 1px solid #334155;
      border-radius: 12px;
      color: #F8FAFC;
    }

    /* DARK MODALS */
    .dark-modal-content {
      background-color: #0F172A;
      color: #F8FAFC;
      border: 1px solid #334155;
    }
    .dark-modal-content .form-control,
    .dark-modal-content .form-select {
      background-color: #1E293B;
      color: #F8FAFC;
      border: 1px solid #334155;
      color-scheme: dark;
    }

    .bg-ctto {
      text-align: right;
      font-size: 0.75rem;
      color: #94A3B8;
      margin-top: 16px;
    }
  </style>
</head>
<body>

  <!-- TOP NAVBAR -->
  <nav class="navbar navbar-expand-lg navbar-dark bg-navy shadow-sm sticky-top">
    <div class="container-fluid px-4 px-lg-5 py-1">
      <a class="navbar-brand" href="adboard.php">
        <span style="color: #0EA5E9;">PICKLED</span>IN
      </a>
      <div class="ms-auto d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-sky btn-sm px-3" data-bs-toggle="modal" data-bs-target="#addcourtmodal">+ COURT</button>
        <button type="button" class="btn btn-royal btn-sm px-3" data-bs-toggle="modal" data-bs-target="#createopenplaymodal">+ OPEN PLAY</button>
        <a href="logout.php" class="btn btn-outline-light btn-sm fw-bold">LOGOUT</a>
      </div>
    </div>
  </nav>

  <!-- CENTERED COMMAND HEADER WITH SINGLE-LINE TELEMETRY STRIP -->
  <header class="admin-command-banner py-5 shadow text-center">
    <div class="container-fluid px-4 px-lg-5">
      <?php echo $adminalert; ?>

      <h1 class="command-title fw-bold mb-4">WELCOME, ADMIN!!!</h1>

      <!-- SINGLE-LINE COMPACT STATS STRIP -->
      <div class="telemetry-strip shadow">
        <div>
          <div class="fw-bold fs-5 text-white lh-1"><?php echo $cntbook; ?></div>
          <small class="text-info fw-bold" style="font-size: 0.7rem;">RESERVATIONS</small>
        </div>
        <div class="telemetry-divider d-none d-sm-block"></div>
        <div>
          <div class="fw-bold fs-5 text-white lh-1"><?php echo $cntplay; ?></div>
          <small class="text-info fw-bold" style="font-size: 0.7rem;">OPEN PLAYS</small>
        </div>
        <div class="telemetry-divider d-none d-sm-block"></div>
        <div>
          <div class="fw-bold fs-5 text-white lh-1"><?php echo $cntcourt; ?></div>
          <small class="text-info fw-bold" style="font-size: 0.7rem;">COURTS</small>
        </div>
        <div class="telemetry-divider d-none d-sm-block"></div>
        <div>
          <div class="fw-bold fs-5 text-white lh-1"><?php echo $cntplayer; ?></div>
          <small class="text-info fw-bold" style="font-size: 0.7rem;">PLAYERS</small>
        </div>
      </div>
    </div>
  </header>

  <!-- MAIN WORKSPACE: LEFT BORDERLESS STACKED BUTTONS + RIGHT CONTENT -->
  <div class="container-fluid px-4 px-lg-5 py-4">
    <div id="adminTabsCard" class="row g-4 align-items-start">

      <!-- LEFT COLUMN: BORDERLESS VERTICAL STACKED BUTTONS -->
      <div class="col-12 col-lg-3 col-xl-2">
        <div class="side-nav-wrap">
          <ul class="nav nav-pills flex-column gap-2" role="tablist">
            <li class="nav-item">
              <button id="tab-bookings-btn" class="nav-link active w-100" data-bs-toggle="pill" data-bs-target="#tab-bookings" type="button">ACTIVE RESERVATIONS</button>
            </li>
            <li class="nav-item">
              <button id="tab-history-btn" class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tab-history" type="button">BOOKING HISTORY</button>
            </li>
            <li class="nav-item">
              <button id="tab-openplays-btn" class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tab-openplays" type="button">OPEN PLAY SESSIONS</button>
            </li>
            <li class="nav-item">
              <button id="tab-courts-btn" class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tab-courts" type="button">PARTNER COURTS</button>
            </li>
            <li class="nav-item">
              <button id="tab-inquiries-btn" class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tab-inquiries" type="button">PLAYER INQUIRIES (<?php echo $cntinq; ?>)</button>
            </li>
          </ul>
        </div>
      </div>

      <!-- RIGHT COLUMN: ACTIVE TAB CONTENT -->
      <div class="col-12 col-lg-9 col-xl-10">
        <div class="card bg-navy text-light border border-secondary rounded-4 shadow-lg p-4">
          <div class="tab-content">

            <!-- TAB 1: ACTIVE / UPCOMING RESERVATIONS -->
            <div class="tab-pane fade show active" id="tab-bookings">
              <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-info mb-0">Active &amp; Upcoming Reservations (<?php echo $cntactivebook; ?>)</h5>
              </div>
              <div class="table-responsive rounded-3 overflow-hidden border border-secondary">
                <table class="table table-dark-custom align-middle small">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>Venue</th>
                      <th>Date &amp; Time</th>
                      <th>Player</th>
                      <th>Rate</th>
                      <th>Status</th>
                      <th>Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $resall = sqlsrv_query($connect, "select * from bookings where booking_date >= '$todaydate' order by booking_date asc, booking_id desc");
                    $hasactive = false;
                    while ($bk = sqlsrv_fetch_array($resall)) {
                        $hasactive = true;
                        echo '
                        <tr>
                          <td class="fw-bold text-info">#' . $bk['booking_id'] . '</td>
                          <td class="fw-bold">' . utf8_encode($bk['venue_name']) . '</td>
                          <td>' . $bk['booking_date'] . ' &bull; ' . $bk['time_slot'] . '</td>
                          <td>' . $bk['player_name'] . '</td>
                          <td>&#8369;' . $bk['rate'] . '</td>
                          <td><span class="badge bg-primary">' . strtoupper($bk['status']) . '</span></td>
                          <td>
                            <form action="adboard.php" method="post" onsubmit="return confirm(\'Cancel this reservation?\');">
                              <input type="hidden" name="booking_id" value="' . $bk['booking_id'] . '">
                              <button type="submit" name="reopen_slot" class="btn btn-outline-danger btn-sm">Cancel</button>
                            </form>
                          </td>
                        </tr>';
                    }
                    if (!$hasactive) {
                        echo '<tr><td colspan="7" class="text-center text-light opacity-75 py-4">No active or upcoming reservations.</td></tr>';
                    }
                    ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- TAB 2: COMPLETED BOOKING HISTORY -->
            <div class="tab-pane fade" id="tab-history">
              <div class="mb-3">
                <h5 class="fw-bold text-info mb-0">Completed Booking History (<?php echo $cnthistbook; ?>)</h5>
              </div>
              <div class="table-responsive rounded-3 overflow-hidden border border-secondary">
                <table class="table table-dark-custom align-middle small">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>Venue</th>
                      <th>Date &amp; Time</th>
                      <th>Player</th>
                      <th>Rate</th>
                      <th>Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $reshist = sqlsrv_query($connect, "select * from bookings where booking_date < '$todaydate' order by booking_date desc, booking_id desc");
                    $hashist = false;
                    while ($hb = sqlsrv_fetch_array($reshist)) {
                        $hashist = true;
                        echo '
                        <tr>
                          <td class="fw-bold text-info">#' . $hb['booking_id'] . '</td>
                          <td class="fw-bold">' . utf8_encode($hb['venue_name']) . '</td>
                          <td>' . $hb['booking_date'] . ' &bull; ' . $hb['time_slot'] . '</td>
                          <td>' . $hb['player_name'] . '</td>
                          <td>&#8369;' . $hb['rate'] . '</td>
                          <td><span class="badge bg-secondary">COMPLETED</span></td>
                        </tr>';
                    }
                    if (!$hashist) {
                        echo '<tr><td colspan="6" class="text-center text-light opacity-75 py-4">No completed bookings in history yet.</td></tr>';
                    }
                    ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- TAB 3: OPEN PLAY SESSIONS (DISPLAY-ONLY EDIT BUTTON) -->
            <div class="tab-pane fade" id="tab-openplays">
              <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-info mb-0">Open Play Sessions (<?php echo $cntplay; ?>)</h5>
                <button type="button" class="btn btn-sky btn-sm px-3" data-bs-toggle="modal" data-bs-target="#createopenplaymodal">+ NEW OPEN PLAY</button>
              </div>
              <div class="row g-3">
                <?php
                $resplays = sqlsrv_query($connect, "select * from open_plays order by play_id asc");
                while ($play = sqlsrv_fetch_array($resplays)) {
                    $pid = $play['play_id'];
                    $jcnt = sqlsrv_fetch_array(sqlsrv_query($connect, "select count(join_id) as total from open_play_joiners where play_id = '$pid'"))['total'];

                    echo '
                    <div class="col-12 col-md-6">
                      <div class="admin-item-card p-3 shadow-sm d-flex justify-content-between align-items-center gap-2 h-100">
                        <div>
                          <span class="badge bg-royal">' . $play['play_date'] . '</span>
                          <span class="badge bg-info text-dark ms-1">Players Joined: ' . $jcnt . ' / 8</span>
                          <div class="fw-bold mt-2 text-white">' . utf8_encode($play['title']) . '</div>
                          <small class="text-light opacity-75 d-block">' . utf8_encode($play['venue_name']) . '</small>
                          <small class="text-info fw-bold">' . $play['time_range'] . ' &bull; &#8369;' . $play['rate'] . '</small>
                        </div>
                        <div class="d-flex flex-column gap-1">
                          <button type="button" class="btn btn-sky btn-sm">Edit</button>
                          <form action="adboard.php" method="post" onsubmit="return confirm(\'Delete this Open Play session?\');">
                            <input type="hidden" name="play_id" value="' . $pid . '">
                            <button type="submit" name="delete_open_play" class="btn btn-outline-danger btn-sm w-100">Delete</button>
                          </form>
                        </div>
                      </div>
                    </div>';
                }
                ?>
              </div>
            </div>

            <!-- TAB 4: PARTNER COURTS DIRECTORY -->
            <div class="tab-pane fade" id="tab-courts">
              <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-info mb-0">Partner Courts Directory (<?php echo $cntcourt; ?>)</h5>
                <button type="button" class="btn btn-sky btn-sm px-3" data-bs-toggle="modal" data-bs-target="#addcourtmodal">+ ADD COURT</button>
              </div>
              <div class="table-responsive rounded-3 overflow-hidden border border-secondary">
                <table class="table table-dark-custom align-middle small">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>City</th>
                      <th>Court Name</th>
                      <th>Address</th>
                      <th>Rate</th>
                      <th>Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $resallcourts = sqlsrv_query($connect, "select * from courts order by court_id asc");
                    while ($ct = sqlsrv_fetch_array($resallcourts)) {
                        $cnameclean = htmlspecialchars(utf8_encode($ct['court_name']), ENT_QUOTES);
                        $caddrclean = htmlspecialchars(utf8_encode($ct['address']), ENT_QUOTES);
                        echo '
                        <tr>
                          <td class="fw-bold text-info">#' . $ct['court_id'] . '</td>
                          <td><span class="badge bg-info text-dark fw-bold">' . strtoupper($ct['city']) . '</span></td>
                          <td class="fw-bold">' . utf8_encode($ct['court_name']) . '</td>
                          <td class="text-light opacity-75">' . utf8_encode($ct['address']) . '</td>
                          <td class="text-info fw-bold">&#8369;' . $ct['hourly_rate'] . ' / hr</td>
                          <td>
                            <button type="button" class="btn btn-sky btn-sm px-3" data-bs-toggle="modal" data-bs-target="#editcourtmodal"
                              onclick="fillEditCourt(' . $ct['court_id'] . ', \'' . $cnameclean . '\', \'' . $caddrclean . '\', ' . $ct['hourly_rate'] . ')">
                              Edit
                            </button>
                          </td>
                        </tr>';
                    }
                    ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- TAB 5: PLAYER INQUIRIES -->
            <div class="tab-pane fade" id="tab-inquiries">
              <div class="mb-3">
                <h5 class="fw-bold text-info mb-0">Player &amp; Venue Inquiries (<?php echo $cntinq; ?>)</h5>
              </div>
              <div class="row g-3">
                <?php
                $resinq = sqlsrv_query($connect, "select * from inquiries order by inquiry_id desc");
                if ($cntinq > 0) {
                    while ($inq = sqlsrv_fetch_array($resinq)) {
                        echo '
                        <div class="col-12 col-md-6">
                          <div class="admin-item-card p-3 shadow-sm h-100">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                              <div>
                                <div class="fw-bold text-white">' . htmlspecialchars($inq['sender_name']) . '</div>
                                <small class="text-info d-block">' . htmlspecialchars($inq['sender_email']) . '</small>
                              </div>
                              <form action="adboard.php" method="post" onsubmit="return confirm(\'Remove this inquiry?\');">
                                <input type="hidden" name="inquiry_id" value="' . $inq['inquiry_id'] . '">
                                <button type="submit" name="delete_inquiry" class="btn btn-outline-danger btn-sm py-0 px-2">Remove</button>
                              </form>
                            </div>
                            <p class="small text-light opacity-75 mb-0">' . htmlspecialchars($inq['message']) . '</p>
                          </div>
                        </div>';
                    }
                } else {
                    echo '<div class="col-12 text-center text-light opacity-75 py-4">No player inquiries yet.</div>';
                }
                ?>
              </div>
            </div>

          </div>
        </div>
      </div>

    </div>

    <div class="bg-ctto">Background Photo CTTO: Paloo PH Court</div>
  </div>

  <!-- ADD COURT MODAL -->
  <div class="modal fade" id="addcourtmodal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content dark-modal-content rounded-3 overflow-hidden">
        <div class="modal-header bg-navy text-white border-bottom border-secondary">
          <h5 class="modal-title fw-bold">Add New Partner Court</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form action="adboard.php" method="post" enctype="multipart/form-data">
          <div class="modal-body p-4">
            <div class="mb-3">
              <label class="form-label fw-bold text-info">City</label>
              <select name="city" class="form-select" required>
                <option value="imus">Imus</option>
                <option value="dasmarinas">Dasmarinas</option>
                <option value="silang">Silang</option>
                <option value="bacoor">Bacoor</option>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Court Name</label>
              <input type="text" class="form-control" name="court_name" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Full Address</label>
              <input type="text" class="form-control" name="address" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Court Amenities / Features</label>
              <input type="text" class="form-control" name="amenities">
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Hourly Rate (PHP)</label>
              <input type="number" class="form-control" name="hourly_rate" value="350" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Upload Court Photo</label>
              <input type="file" class="form-control" name="court_image" accept=".jpg,.png,.jpeg,.gif" required>
            </div>
          </div>
          <div class="modal-footer border-secondary">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="add_court" class="btn btn-sky px-4">Save New Court</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- EDIT COURT MODAL -->
  <div class="modal fade" id="editcourtmodal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content dark-modal-content rounded-3 overflow-hidden">
        <div class="modal-header bg-navy text-white border-bottom border-secondary">
          <h5 class="modal-title fw-bold">Edit Partner Court</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form action="adboard.php" method="post">
          <div class="modal-body p-4">
            <input type="hidden" name="court_id" id="editCourtId">
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Court Name</label>
              <input type="text" class="form-control" name="court_name" id="editCourtName" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Full Address</label>
              <input type="text" class="form-control" name="address" id="editCourtAddr" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Hourly Rate (PHP)</label>
              <input type="number" class="form-control" name="hourly_rate" id="editCourtRate" required>
            </div>
          </div>
          <div class="modal-footer border-secondary">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="edit_court" class="btn btn-sky px-4">Save Changes</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- CREATE OPEN PLAY MODAL -->
  <div class="modal fade" id="createopenplaymodal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content dark-modal-content rounded-3 overflow-hidden">
        <div class="modal-header bg-navy text-white border-bottom border-secondary">
          <h5 class="modal-title fw-bold">Create New Open Play Session</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form action="adboard.php" method="post">
          <div class="modal-body p-4">
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Venue Name</label>
              <select name="venue_name" class="form-select" required>
                <?php
                $resmodalvenue = sqlsrv_query($connect, "select * from courts order by court_id asc");
                while ($mv = sqlsrv_fetch_array($resmodalvenue)) {
                    $label = utf8_encode($mv['court_name']) . ' - ' . $mv['city'];
                    echo '<option value="' . $label . '">' . $label . '</option>';
                }
                ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Session Title</label>
              <input type="text" class="form-control" name="title" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Date</label>
              <input type="date" class="form-control" name="play_date" value="<?php echo $todaydate; ?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Time Range</label>
              <input type="text" class="form-control" name="time_range" value="6:00 pm - 10:00 pm" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold text-info">Rate (PHP)</label>
              <input type="number" class="form-control" name="rate" value="250" required>
            </div>
          </div>
          <div class="modal-footer border-secondary">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="create_open_play" class="btn btn-sky px-4">Save Session</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function fillEditCourt(id, name, addr, rate) {
      document.getElementById('editCourtId').value = id;
      document.getElementById('editCourtName').value = name;
      document.getElementById('editCourtAddr').value = addr;
      document.getElementById('editCourtRate').value = rate;
    }
  </script>
</body>
</html>