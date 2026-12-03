<?php
// connect database and set timezone
include 'dbconnect.php';
date_default_timezone_set("Asia/Manila");

$todaydate = date("Y-m-d");

// reset old open play sessions daily
$chk_past_op = sqlsrv_query($connect, "SELECT play_id FROM open_plays WHERE play_date < '$todaydate'");
$has_past_op = false;
while ($pop = sqlsrv_fetch_array($chk_past_op)) {
    $has_past_op = true;
    $old_pid = $pop['play_id'];
    sqlsrv_query($connect, "DELETE FROM open_play_joiners WHERE play_id = '$old_pid'");
}
if ($has_past_op) {
    sqlsrv_query($connect, "UPDATE open_plays SET play_date = '$todaydate' WHERE play_date < '$todaydate'");
}

// player registration
if (isset($_POST['register_player'])) {
    $email = $_POST['email'];
    $username = $_POST['username'];
    $password = $_POST['password'];
    $fname = $_POST['first_name'];
    $mi = $_POST['middle_initial'];
    $lname = $_POST['last_name'];
    $mobile = $_POST['mobile_number'];
    $bdate = $_POST['birth_date'];
    $city = $_POST['city'];
    $bio = $_POST['bio'];
    $skill_level = $_POST['skill_level'];

    // check if email already exists
    $chkemail = sqlsrv_query($connect, "SELECT * FROM players WHERE email = '$email'");
    if (sqlsrv_fetch_array($chkemail)) {
        echo "<script>alert('Email is already registered! Please login instead.'); window.location.href='pickledin.html';</script>";
        exit();
    }

    // save new player to database
    $sqlreg = "INSERT INTO players (email, password, username, first_name, middle_initial, last_name, mobile_number, birth_date, city, bio, skill_level)
               VALUES ('$email', '$password', '$username', '$fname', '$mi', '$lname', '$mobile', '$bdate', '$city', '$bio', '$skill_level')";
    $resreg = sqlsrv_query($connect, $sqlreg);

    if ($resreg) {
        // get new player id
        $sql2 = "SELECT MAX(player_id) AS PLAYERID FROM players";
        $result2 = sqlsrv_query($connect, $sql2);
        $playerarray = sqlsrv_fetch_array($result2);
        $newpid = $playerarray['PLAYERID'];

        // upload profile picture
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['name'] != "") {
            $destination = "uploads/";
            $filename = basename($_FILES['profile_picture']['name']);
            $targetfilepath = $destination . $filename;
            $allowfile = array('jpg', 'png', 'jpeg', 'gif');
            $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

            if (in_array(strtolower($filetype), $allowfile)) {
                $finalfolder = move_uploaded_file($_FILES['profile_picture']['tmp_name'], $targetfilepath);
                if ($finalfolder) {
                    $sql3 = "INSERT INTO uploads (filename, filepath, date_uploaded, playerid)
                             VALUES ('$filename', '$targetfilepath', GETDATE(), '$newpid')";
                    sqlsrv_query($connect, $sql3);
                }
            }
        }

        // save session and go to dashboard
        $_SESSION['player_id'] = $newpid;
        $_SESSION['flash_msg'] = '<div class="alert alert-success fw-bold">Registration complete! Welcome to PickledIn!</div>';
        header("Location: pdboard.php");
        exit();
    } else {
        echo "<script>alert('Registration failed. Please check your inputs.'); window.location.href='playerregistration.html';</script>";
        exit();
    }
}

// player login check
if (isset($_POST['login_player'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $sql = "SELECT * FROM players WHERE email = '$email' AND password = '$password'";
    $result = sqlsrv_query($connect, $sql);
    $row = sqlsrv_fetch_array($result);

    if ($row) {
        $_SESSION['player_id'] = $row['player_id'];
        header("Location: pdboard.php");
        exit();
    } else {
        echo "<script>alert('Invalid email or password!'); window.location.href='pickledin.html';</script>";
        exit();
    }
}

// redirect if not logged in
if (!isset($_SESSION['player_id'])) {
    header("Location: pickledin.html");
    exit();
}

$activeid = $_SESSION['player_id'];

// get player info
$sqlplayer = "SELECT * FROM players WHERE player_id = '$activeid'";
$resplayer = sqlsrv_query($connect, $sqlplayer);
$player = sqlsrv_fetch_array($resplayer);

$firstname = $player['first_name'];
$displayuser = !empty($player['username']) ? $player['username'] : $firstname;
$fullname = $player['first_name'] . ' ' . $player['middle_initial'] . '. ' . $player['last_name'];
$skill = $player['skill_level'];

// book a court
if (isset($_POST['book_court'])) {
    $courtid = $_POST['court_id'];
    $bdate = $_POST['booking_date'];
    $selectedslots = isset($_POST['time_slots']) ? $_POST['time_slots'] : array();

    if (empty($selectedslots)) {
        $_SESSION['flash_msg'] = '<div class="alert alert-warning fw-bold">Please select at least one time slot.</div>';
    } else {
        $cres = sqlsrv_query($connect, "SELECT * FROM courts WHERE court_id = '$courtid'");
        $crow = sqlsrv_fetch_array($cres);
        $vname = $crow['court_name'];
        $rate = $crow['hourly_rate'];

        $bookedcount = 0;
        $skippedslots = array();

        // check each slot and save booking
        foreach ($selectedslots as $tslot) {
            $checksql = "SELECT * FROM bookings WHERE court_id = '$courtid' AND booking_date = '$bdate' AND time_slot = '$tslot'";
            $checkres = sqlsrv_query($connect, $checksql);
            if (sqlsrv_fetch_array($checkres)) {
                $skippedslots[] = $tslot;
            } else {
                $sqlbook = "INSERT INTO bookings (player_id, player_name, court_id, venue_name, booking_date, time_slot, rate, status)
                            VALUES ('$activeid', '$fullname', '$courtid', '$vname', '$bdate', '$tslot', '$rate', 'paid & reserved')";
                sqlsrv_query($connect, $sqlbook);
                $bookedcount++;
            }
        }

        // show booking status message
        if ($bookedcount > 0 && empty($skippedslots)) {
            $_SESSION['flash_msg'] = '<div class="alert alert-success fw-bold">Successfully reserved ' . $bookedcount . ' court slot(s)!</div>';
        } elseif ($bookedcount > 0 && !empty($skippedslots)) {
            $_SESSION['flash_msg'] = '<div class="alert alert-info fw-bold">Reserved ' . $bookedcount . ' slot(s). Skipped unavailable: ' . implode(', ', $skippedslots) . '</div>';
        } else {
            $_SESSION['flash_msg'] = '<div class="alert alert-danger fw-bold">Sorry! Selected time slot(s) are already booked.</div>';
        }
    }
    header("Location: pdboard.php");
    exit();
}

// join open play
if (isset($_POST['join_open_play'])) {
    $playid = $_POST['play_id'];
    $chkjoin = sqlsrv_query($connect, "SELECT * FROM open_play_joiners WHERE play_id = '$playid' AND player_id = '$activeid'");
    if (sqlsrv_fetch_array($chkjoin)) {
        $_SESSION['flash_msg'] = '<div class="alert alert-info fw-bold">You already joined this Open Play session today.</div>';
    } else {
        $cntres = sqlsrv_query($connect, "SELECT COUNT(join_id) AS total FROM open_play_joiners WHERE play_id = '$playid'");
        $totaljoined = sqlsrv_fetch_array($cntres)['total'];

        if ($totaljoined >= 8) {
            $_SESSION['flash_msg'] = '<div class="alert alert-danger fw-bold">Sorry, this Open Play session is already full (8/8 players).</div>';
        } else {
            // save joiner and add to bookings
            sqlsrv_query($connect, "INSERT INTO open_play_joiners (play_id, player_id, player_name) VALUES ('$playid', '$activeid', '$fullname')");

            $pres = sqlsrv_query($connect, "SELECT * FROM open_plays WHERE play_id = '$playid'");
            $prow = sqlsrv_fetch_array($pres);
            $vname = $prow['venue_name'] . " (" . $prow['title'] . ")";
            $trange = $prow['time_range'];
            $rate = $prow['rate'];

            sqlsrv_query($connect, "INSERT INTO bookings (player_id, player_name, court_id, venue_name, booking_date, time_slot, rate, status)
                                    VALUES ('$activeid', '$fullname', 0, '$vname', '$todaydate', '$trange', '$rate', 'open play joined')");

            $_SESSION['flash_msg'] = '<div class="alert alert-success fw-bold">Successfully joined Open Play!</div>';
        }
    }
    header("Location: pdboard.php");
    exit();
}

// leave open play
if (isset($_POST['leave_open_play'])) {
    $playid = $_POST['play_id'];
    $pres = sqlsrv_query($connect, "SELECT * FROM open_plays WHERE play_id = '$playid'");
    $prow = sqlsrv_fetch_array($pres);
    $vname = $prow['venue_name'] . " (" . $prow['title'] . ")";

    sqlsrv_query($connect, "DELETE FROM open_play_joiners WHERE play_id = '$playid' AND player_id = '$activeid'");
    sqlsrv_query($connect, "DELETE FROM bookings WHERE player_id = '$activeid' AND venue_name = '$vname' AND booking_date = '$todaydate' AND status = 'open play joined'");

    $_SESSION['flash_msg'] = '<div class="alert alert-warning fw-bold">You have left the Open Play session.</div>';
    header("Location: pdboard.php");
    exit();
}

// get flash alert message
$alertmsg = "";
if (isset($_SESSION['flash_msg'])) {
    $alertmsg = $_SESSION['flash_msg'];
    unset($_SESSION['flash_msg']);
}

// get player profile photo
$sqlpic = "SELECT TOP(1) filepath FROM uploads WHERE playerid = '$activeid' ORDER BY upload_id DESC";
$respic = sqlsrv_query($connect, $sqlpic);
$picrow = sqlsrv_fetch_array($respic);

if ($picrow && $picrow['filepath'] != "" && file_exists($picrow['filepath'])) {
    $profilepic = $picrow['filepath'];
} else {
    $profilepic = "https://placehold.co/220x220/0F172A/0EA5E9?text=PLAYER";
}

// list of court time slots
$allslots = array(
    "6:00 am - 7:00 am",
    "7:00 am - 8:00 am",
    "8:00 am - 9:00 am",
    "9:00 am - 10:00 am",
    "4:00 pm - 5:00 pm",
    "5:00 pm - 6:00 pm",
    "6:00 pm - 7:00 pm",
    "7:00 pm - 8:00 pm"
);

// get all courts for dropdown and booking box
$modalcourts = array();
$resmodalcourts = sqlsrv_query($connect, "SELECT * FROM courts ORDER BY city ASC");
while ($mc = sqlsrv_fetch_array($resmodalcourts)) {
    $modalcourts[] = $mc;
}
$firstcourtid = !empty($modalcourts) ? $modalcourts[0]['court_id'] : 0;
$firstcourtname = !empty($modalcourts) ? utf8_encode($modalcourts[0]['court_name']) : "Select a Court";
$firstcourtrate = !empty($modalcourts) ? $modalcourts[0]['hourly_rate'] : 350;
$firstcourtimg = !empty($modalcourts) ? $modalcourts[0]['image_url'] : "https://pickleballcourtexperts.com/wp-content/uploads/picklball-size-court.jpg";
$firstcourtaddr = !empty($modalcourts) ? utf8_encode($modalcourts[0]['address']) : "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PickledIn | Player Dashboard</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
  <style>
    /* body and ui font */
    body, p, span, div, td, th, input, select, textarea, button, a, label, small {
      font-family: 'Century Gothic', 'Trebuchet MS', sans-serif !important;
    }

    /* headings font */
    h1, h2, h3, h4, h5, h6, .modal-title, .card-title {
      font-family: 'Palatino Linotype', 'Book Antiqua', 'Georgia', serif !important;
      letter-spacing: 0.6px;
    }

    /* brand logo font */
    .navbar-brand, .navbar-brand span {
      font-family: 'Garamond', 'Baskerville', 'Palatino Linotype', serif !important;
      font-size: 1.85rem !important;
      letter-spacing: 4px;
      font-weight: 700 !important;
    }

    /* page background and colors */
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

    /* player profile banner */
    .player-top-hero {
      background-image: linear-gradient(135deg, rgba(15, 23, 42, 0.91) 0%, rgba(30, 58, 138, 0.85) 55%, rgba(3, 105, 161, 0.80) 100%),
                        url('https://pickleballcourtexperts.com/wp-content/uploads/picklball-size-court.jpg');
      background-size: cover;
      background-position: center;
      color: #FFFFFF;
      min-height: 330px;
      display: flex;
      align-items: center;
    }

    .hello-heading {
      font-size: 2.55rem;
      line-height: 1.1;
      letter-spacing: 1px;
      white-space: nowrap;
    }

    /* circular avatar image */
    .avatar-circle-matched {
      width: 220px;
      height: 220px;
      border-radius: 50%;
      object-fit: cover;
      flex-shrink: 0;
    }

    /* quick tab links */
    .quick-nav-link {
      color: #E0F2FE;
      font-weight: bold;
      font-size: 0.85rem;
      letter-spacing: 1.2px;
      text-decoration: underline;
      text-underline-offset: 4px;
      cursor: pointer;
    }

    /* upcoming play date box */
    .upcoming-date-col {
      min-width: 88px;
      text-align: center;
      border-left: 1px solid #334155;
      padding-left: 12px;
    }

    /* custom buttons */
    .btn-royal {
      background-color: #2563EB !important;
      border-color: #2563EB !important;
      color: #ffffff !important;
      font-weight: bold;
      letter-spacing: 1px;
      border-radius: 8px;
    }
    .btn-royal:hover { background-color: #1D4ED8 !important; }

    .btn-sky {
      background-color: #0EA5E9 !important;
      border-color: #0EA5E9 !important;
      color: #0F172A !important;
      font-weight: bold;
      letter-spacing: 1px;
      border-radius: 8px;
    }
    .btn-sky:hover { background-color: #38BDF8 !important; }

    /* left sidebar buttons */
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

    /* venue image container */
    .venue-img-wrap {
      position: relative;
      height: 100%;
      min-height: 190px;
      overflow: hidden;
      background-color: #090D16;
    }
    .venue-img-wrap img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .venue-price-tag {
      position: absolute;
      bottom: 10px;
      left: 10px;
    }

    /* sticky right booking panel */
    .sticky-booking-panel {
      position: sticky;
      top: 84px;
    }

    .panel-solid-header {
      background-color: #2563EB !important;
    }

    .panel-court-img {
      width: 100%;
      height: 180px;
      object-fit: cover;
    }

    .modal-court-preview {
      width: 100%;
      height: 225px;
      object-fit: cover;
    }

    /* background photo credit */
    .bg-ctto {
      text-align: right;
      font-size: 0.75rem;
      color: #94A3B8;
      margin-top: 16px;
    }
  </style>
</head>
<body>

  <nav class="navbar navbar-expand-lg navbar-dark bg-navy shadow-sm sticky-top">
    <div class="container-fluid px-4 px-lg-5 py-1">
      <a class="navbar-brand" href="pdboard.php"><span style="color: #0EA5E9;">PICKLED</span>IN</a>
      <div class="ms-auto d-flex gap-2">
        <button type="button" class="btn btn-sky btn-sm px-3" data-bs-toggle="modal" data-bs-target="#quickbookmodal">+ BOOK COURT</button>
        <a href="logout.php" class="btn btn-outline-light btn-sm fw-bold">LOGOUT</a>
      </div>
    </div>
  </nav>

  <header class="player-top-hero py-5 shadow">
    <div class="container-fluid px-4 px-lg-5">
      <?php echo $alertmsg; ?>

      <div class="row g-4 align-items-center">
        <div class="col-12 col-lg-7">
          <div class="d-flex flex-column flex-sm-row align-items-center gap-4">
            <img src="<?php echo $profilepic; ?>" alt="player avatar" class="avatar-circle-matched border border-3 border-secondary shadow-lg">

            <div class="text-center text-sm-start">
              <h1 class="hello-heading fw-bold mb-1">HELLO <?php echo strtoupper(htmlspecialchars($displayuser)); ?>!</h1>
              <div class="fw-bold text-info"><?php echo strtoupper($fullname); ?></div>
              <?php if (!empty($player['bio'])): ?>
                <small class="text-light opacity-75 fst-italic d-block mt-1">&ldquo;<?php echo htmlspecialchars($player['bio']); ?>&rdquo;</small>
              <?php endif; ?>

              <div class="d-flex flex-wrap justify-content-center justify-content-sm-start gap-2 mt-3">
                <span class="badge bg-navy text-white px-3 py-2"><?php echo strtoupper($skill); ?></span>
                <span class="badge bg-navy text-white px-3 py-2"><?php echo htmlspecialchars($player['city']); ?></span>
              </div>

              <div class="mt-3">
                <button type="button" class="btn btn-sky px-4 py-2">EDIT PROFILE</button>
              </div>

              <div class="d-flex flex-wrap justify-content-center justify-content-sm-start gap-4 pt-3">
                <a class="quick-nav-link" onclick="openDashboardTab('tab-venues-btn')">COURTS</a>
                <a class="quick-nav-link" onclick="openDashboardTab('tab-openplays-btn')">OPEN PLAYS</a>
                <a class="quick-nav-link" onclick="openDashboardTab('tab-bookings-btn')">BOOKINGS</a>
                <a class="quick-nav-link" onclick="openDashboardTab('tab-history-btn')">PLAY HISTORY</a>
              </div>
            </div>
          </div>
        </div>

        <aside class="col-12 col-lg-5">
          <h4 class="fw-bold mb-3">MY UPCOMING PLAYS:</h4>
          <div class="d-flex flex-column gap-2">
            <?php
            $resup = sqlsrv_query($connect, "SELECT TOP(3) venue_name, booking_date, time_slot, status FROM bookings WHERE player_id = '$activeid' AND booking_date >= '$todaydate' ORDER BY booking_date ASC, booking_id DESC");
            $hasup = false;
            while ($up = sqlsrv_fetch_array($resup)) {
                $hasup = true;
                $ts = strtotime($up['booking_date']);
                $daynum = date("d", $ts);
                $monstr = strtoupper(date("F", $ts));
                $badge_html = ($up['status'] == 'open play joined')
                    ? '<span class="badge bg-info text-dark fw-bold mb-1">OPEN PLAY</span>'
                    : '<span class="badge bg-primary fw-bold mb-1">COURT RESERVATION</span>';

                echo '
                <div class="card bg-navy text-white border-0 shadow-sm rounded-3 px-3 py-2">
                  <div class="d-flex justify-content-between align-items-center gap-3">
                    <div class="overflow-hidden">
                      ' . $badge_html . '
                      <h6 class="fw-bold mb-0 text-uppercase text-truncate text-white">' . utf8_encode($up['venue_name']) . '</h6>
                      <small class="text-light opacity-75 fw-bold">' . strtoupper($up['time_slot']) . '</small>
                    </div>
                    <div class="upcoming-date-col">
                      <div class="fw-bold fs-4 lh-1 text-white">' . $daynum . '</div>
                      <small class="fw-bold text-light opacity-75">' . $monstr . '</small>
                    </div>
                  </div>
                </div>';
            }
            if (!$hasup) {
                echo '
                <div class="card bg-navy text-white border-0 shadow-sm rounded-3 text-center py-4 px-3">
                  <div class="fw-bold text-white">No upcoming plays scheduled yet.</div>
                  <small class="text-light opacity-75">Book a court or join an Open Play session below!</small>
                </div>';
            }
            ?>
          </div>
        </aside>
      </div>
    </div>
  </header>

  <main class="container-fluid px-4 px-lg-5 py-4">
    <div id="dashboardTabsCard" class="row g-4 align-items-start">

      <div class="col-12 col-lg-3 col-xl-2">
        <nav class="side-nav-wrap">
          <ul class="nav nav-pills flex-column gap-2" role="tablist">
            <li class="nav-item"><button id="tab-venues-btn" class="nav-link active w-100" data-bs-toggle="pill" data-bs-target="#tab-venues" type="button">EXPLORE ALL VENUES</button></li>
            <li class="nav-item"><button id="tab-openplays-btn" class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tab-openplays" type="button">AVAILABLE OPEN PLAYS</button></li>
            <li class="nav-item"><button id="tab-bookings-btn" class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tab-bookings" type="button">UPCOMING BOOKINGS</button></li>
            <li class="nav-item"><button id="tab-history-btn" class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tab-history" type="button">PLAY HISTORY</button></li>
          </ul>
        </nav>
      </div>

      <div class="col-12 col-lg-9 col-xl-10">
        <div class="card bg-navy text-light border border-secondary rounded-4 shadow-lg p-4">
          <div class="tab-content">

            <section class="tab-pane fade show active" id="tab-venues">
              <div class="row g-4">
                <div class="col-12 col-xl-8">
                  <div class="card bg-slate-navy border border-secondary rounded-3 p-3 mb-3">
                    <div class="row g-2">
                      <div class="col-12 col-md-5">
                        <select id="venueCityFilter" class="form-select bg-navy text-light border-secondary fw-bold" onchange="filterVenueCatalog()">
                          <option value="all">All Cities in Cavite</option>
                          <option value="imus">Imus</option>
                          <option value="dasmarinas">Dasmari&ntilde;as</option>
                          <option value="silang">Silang</option>
                          <option value="bacoor">Bacoor</option>
                        </select>
                      </div>
                      <div class="col-12 col-md-7">
                        <select id="venueCourtFilter" class="form-select bg-navy text-light border-secondary fw-bold" onchange="filterVenueCatalog()">
                          <option value="all">All Pickleball Courts</option>
                          <?php foreach ($modalcourts as $mc): ?>
                            <option value="<?php echo $mc['court_id']; ?>">
                              <?php echo strtoupper($mc['city']) . ' - ' . utf8_encode($mc['court_name']); ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    </div>
                  </div>

                  <div class="row g-3" id="venueCatalogGrid">
                    <?php
                    $resvenues = sqlsrv_query($connect, "SELECT * FROM courts ORDER BY city ASC");
                    $vidx = 0;
                    while ($c = sqlsrv_fetch_array($resvenues)) {
                        $cid = $c['court_id'];
                        $cname = utf8_encode($c['court_name']);
                        $ccityraw = strtolower($c['city']);
                        $ccity = strtoupper($c['city']);
                        $caddr = utf8_encode($c['address']);
                        $crate = $c['hourly_rate'];
                        $cimg = $c['image_url'];
                        $selclass = ($vidx == 0) ? "border border-primary border-2 bg-primary bg-opacity-25" : "border border-secondary bg-slate-navy";
                        $vidx++;

                        echo '
                        <div class="col-12 col-md-6 venue-item-col" data-city="' . $ccityraw . '" data-courtid="' . $cid . '">
                          <article class="card venue-card text-light ' . $selclass . ' rounded-3 overflow-hidden shadow-sm h-100" id="venuecard-' . $cid . '"
                               style="cursor: pointer;"
                               onclick="selectvenuecard(' . $cid . ', \'' . htmlspecialchars($cname, ENT_QUOTES) . '\', \'' . htmlspecialchars($caddr, ENT_QUOTES) . '\', ' . $crate . ', \'' . htmlspecialchars($cimg, ENT_QUOTES) . '\')">
                            <div class="row g-0 h-100">
                              <div class="col-12 col-sm-5">
                                <div class="venue-img-wrap">
                                  <img src="' . $cimg . '" alt="' . htmlspecialchars($cname) . '">
                                  <span class="badge bg-navy text-success border border-success venue-price-tag">&#8369;' . $crate . ' / HR</span>
                                </div>
                              </div>
                              <div class="col-12 col-sm-7">
                                <div class="p-3 d-flex flex-column justify-content-between h-100">
                                  <div>
                                    <span class="badge bg-info text-dark fw-bold mb-2">' . $ccity . '</span>
                                    <h6 class="fw-bold mb-1 text-white">' . htmlspecialchars($cname) . '</h6>
                                    <small class="text-light opacity-75 d-block">' . htmlspecialchars($caddr) . '</small>
                                  </div>
                                  <div class="pt-2 mt-3 border-top border-secondary d-flex justify-content-between align-items-center">
                                    <small class="text-info fw-bold">Pick schedule</small>
                                    <span class="btn btn-royal btn-sm px-3 py-1">SELECT &rarr;</span>
                                  </div>
                                </div>
                              </div>
                            </div>
                          </article>
                        </div>';
                    }
                    ?>
                  </div>
                </div>

                <div class="col-12 col-xl-4">
                  <div id="directbookingbox" class="card bg-slate-navy text-light border border-secondary rounded-4 overflow-hidden sticky-booking-panel shadow-lg">
                    <div class="card-header panel-solid-header text-white p-3">
                      <h5 class="fw-bold mb-0" id="selectedvenuename"><?php echo htmlspecialchars($firstcourtname) . ' (₱' . $firstcourtrate . ' / hr)'; ?></h5>
                      <small class="text-light opacity-75 d-block mt-1" id="selectedvenueaddr"><?php echo htmlspecialchars($firstcourtaddr); ?></small>
                    </div>

                    <div class="card-body p-4">
                      <img id="selectedvenueimg" src="<?php echo htmlspecialchars($firstcourtimg); ?>" alt="Selected Court" class="panel-court-img rounded-3 mb-3 shadow-sm">

                      <form action="pdboard.php" method="post">
                        <input type="hidden" name="court_id" id="directcourtid" value="<?php echo $firstcourtid; ?>">

                        <label class="form-label fw-bold small text-info">1. Choose Date</label>
                        <input type="date" class="form-control bg-navy text-light border-secondary mb-3" name="booking_date" min="<?php echo $todaydate; ?>" value="<?php echo $todaydate; ?>" required style="color-scheme: dark;">

                        <label class="form-label fw-bold small text-info">2. Select Time Slot(s) &mdash; Single or Multiple</label>
                        <div class="row g-2 mb-3">
                          <?php foreach ($allslots as $idx => $slabel): ?>
                            <div class="col-6">
                              <div class="form-check bg-navy border border-secondary rounded-2 px-2 py-2">
                                <input class="form-check-input ms-0 me-1" type="checkbox" name="time_slots[]" value="<?php echo $slabel; ?>" id="dslot_<?php echo $idx; ?>">
                                <label class="form-check-label small fw-bold text-light" for="dslot_<?php echo $idx; ?>"><?php echo strtoupper($slabel); ?></label>
                              </div>
                            </div>
                          <?php endforeach; ?>
                        </div>

                        <div class="d-grid">
                          <button type="submit" name="book_court" class="btn btn-sky py-2 shadow-sm">CONFIRM RESERVATION &rarr;</button>
                        </div>
                      </form>
                    </div>
                  </div>
                </div>
              </div>
            </section>

            <section class="tab-pane fade" id="tab-openplays">
              <div class="mb-3">
                <small class="text-info">Open Play rosters reset daily so a fresh batch of players can join every day.</small>
              </div>
              <div class="row g-3">
                <?php
                $resplays = sqlsrv_query($connect, "SELECT * FROM open_plays WHERE play_date >= '$todaydate' ORDER BY play_date ASC, play_id ASC");
                $hasavailplays = false;
                while ($prow = sqlsrv_fetch_array($resplays)) {
                    $hasavailplays = true;
                    $pid = $prow['play_id'];
                    $maxslots = 8;
                    $opvenue = utf8_encode($prow['venue_name']);

                    // match venue photo
                    $op_img = "https://pickleballcourtexperts.com/wp-content/uploads/picklball-size-court.jpg";
                    foreach ($modalcourts as $mc_item) {
                        $mc_name = utf8_encode($mc_item['court_name']);
                        if (stripos($opvenue, $mc_name) !== false) {
                            $op_img = $mc_item['image_url'];
                            break;
                        }
                    }

                    // count joiners and check if already joined
                    $joinres = sqlsrv_query($connect, "SELECT player_id FROM open_play_joiners WHERE play_id = '$pid'");
                    $totaljoined = 0;
                    $alreadyjoined = false;

                    while ($jrow = sqlsrv_fetch_array($joinres)) {
                        $totaljoined++;
                        if ($jrow['player_id'] == $activeid) {
                            $alreadyjoined = true;
                        }
                    }

                    $slotsleft = max(0, $maxslots - $totaljoined);
                    $fillpercent = min(100, round(($totaljoined / $maxslots) * 100));

                    echo '
                    <div class="col-12 col-lg-6">
                      <article class="card bg-slate-navy text-light border border-secondary rounded-3 overflow-hidden shadow-sm h-100">
                        <div class="row g-0 h-100">
                          <div class="col-12 col-sm-5">
                            <div class="venue-img-wrap">
                              <img src="' . htmlspecialchars($op_img) . '" alt="' . htmlspecialchars($opvenue) . '">
                              <span class="badge bg-navy text-success border border-success venue-price-tag">&#8369;' . $prow['rate'] . ' / PLAYER</span>
                            </div>
                          </div>
                          <div class="col-12 col-sm-7">
                            <div class="p-3 d-flex flex-column justify-content-between h-100">
                              <div>
                                <span class="badge bg-royal mb-2">' . $prow['play_date'] . ' &bull; ' . $prow['time_range'] . '</span>
                                <h5 class="fw-bold mb-1 text-white">' . utf8_encode($prow['title']) . '</h5>
                                <small class="text-light opacity-75 d-block mb-3">' . htmlspecialchars($opvenue) . '</small>

                                <div class="progress bg-navy mb-2" style="height: 8px;">
                                  <div class="progress-bar bg-info" role="progressbar" style="width: ' . $fillpercent . '%;"></div>
                                </div>
                                <div>
                                  <span class="badge bg-info text-dark">' . $totaljoined . ' Players Joined</span>
                                  <span class="badge bg-success ms-1">' . $slotsleft . ' Available Slots Left</span>
                                </div>
                              </div>
                              <div class="pt-2 mt-3 border-top border-secondary d-flex justify-content-end">
                                <form action="pdboard.php" method="post">
                                  <input type="hidden" name="play_id" value="' . $pid . '">';
                    if ($alreadyjoined) {
                        echo '<button type="submit" name="leave_open_play" class="btn btn-outline-danger btn-sm fw-bold px-4">LEAVE GAME</button>';
                    } elseif ($slotsleft == 0) {
                        echo '<button type="button" class="btn btn-secondary btn-sm fw-bold px-4" disabled>SESSION FULL</button>';
                    } else {
                        echo '<button type="submit" name="join_open_play" class="btn btn-royal btn-sm px-4">JOIN GAME</button>';
                    }
                    echo '
                                </form>
                              </div>
                            </div>
                          </div>
                        </div>
                      </article>
                    </div>';
                }
                if (!$hasavailplays) {
                    echo '<div class="col-12 text-center text-light opacity-75 py-4">No upcoming Open Play sessions available right now.</div>';
                }
                ?>
              </div>
            </section>

            <section class="tab-pane fade" id="tab-bookings">
              <h5 class="fw-bold text-info mb-2">Reserved Private Courts</h5>
              <div class="table-responsive border border-secondary rounded-3 mb-4">
                <table class="table table-dark table-hover align-middle mb-0 small">
                  <thead>
                    <tr>
                      <th>Booking ID</th>
                      <th>Court / Venue</th>
                      <th>Date</th>
                      <th>Time Slot</th>
                      <th>Rate</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $rescourts = sqlsrv_query($connect, "SELECT * FROM bookings WHERE player_id = '$activeid' AND status = 'paid & reserved' AND booking_date >= '$todaydate' ORDER BY booking_date ASC, booking_id DESC");
                    $hascourtbook = false;
                    while ($rows = sqlsrv_fetch_array($rescourts)) {
                        $hascourtbook = true;
                        echo '
                        <tr>
                          <td class="fw-bold text-info">#' . $rows['booking_id'] . '</td>
                          <td class="fw-bold">' . utf8_encode($rows['venue_name']) . '</td>
                          <td>' . $rows['booking_date'] . '</td>
                          <td>' . $rows['time_slot'] . '</td>
                          <td>&#8369;' . $rows['rate'] . '</td>
                        </tr>';
                    }
                    if (!$hascourtbook) {
                        echo '<tr><td colspan="5" class="text-center text-light opacity-75 py-3">No upcoming private court reservations.</td></tr>';
                    }
                    ?>
                  </tbody>
                </table>
              </div>

              <h5 class="fw-bold text-info mb-2">Joined Open Play Sessions (Today)</h5>
              <div class="table-responsive border border-secondary rounded-3">
                <table class="table table-dark table-hover align-middle mb-0 small">
                  <thead>
                    <tr>
                      <th>Booking ID</th>
                      <th>Open Play Session</th>
                      <th>Date</th>
                      <th>Time Range</th>
                      <th>Fee</th>
                      <th>Joined &amp; Slots Left</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $resopbook = sqlsrv_query($connect, "SELECT * FROM bookings WHERE player_id = '$activeid' AND status = 'open play joined' AND booking_date >= '$todaydate' ORDER BY booking_date ASC, booking_id DESC");
                    $hasopbook = false;
                    while ($rows = sqlsrv_fetch_array($resopbook)) {
                        $hasopbook = true;
                        $vname_full = $rows['venue_name'];
                        $joinedcount = 1;
                        $maxcap = 8;

                        // count total joiners for this session
                        $opmatch = sqlsrv_query($connect, "SELECT play_id, venue_name, title FROM open_plays");
                        while ($opm = sqlsrv_fetch_array($opmatch)) {
                            $expected = $opm['venue_name'] . " (" . $opm['title'] . ")";
                            if ($expected == $vname_full) {
                                $mpid = $opm['play_id'];
                                $cjr = sqlsrv_query($connect, "SELECT COUNT(join_id) AS total FROM open_play_joiners WHERE play_id = '$mpid'");
                                $joinedcount = sqlsrv_fetch_array($cjr)['total'];
                                break;
                            }
                        }
                        $slotsrem = max(0, $maxcap - $joinedcount);

                        echo '
                        <tr>
                          <td class="fw-bold text-info">#' . $rows['booking_id'] . '</td>
                          <td class="fw-bold">' . utf8_encode($rows['venue_name']) . '</td>
                          <td>' . $rows['booking_date'] . '</td>
                          <td>' . $rows['time_slot'] . '</td>
                          <td>&#8369;' . $rows['rate'] . '</td>
                          <td>
                            <span class="badge bg-info text-dark">' . $joinedcount . ' / ' . $maxcap . ' Joined</span>
                            <span class="badge bg-success ms-1">' . $slotsrem . ' Slots Left</span>
                          </td>
                        </tr>';
                    }
                    if (!$hasopbook) {
                        echo '<tr><td colspan="6" class="text-center text-light opacity-75 py-3">No Open Play sessions joined today.</td></tr>';
                    }
                    ?>
                  </tbody>
                </table>
              </div>
            </section>

            <section class="tab-pane fade" id="tab-history">
              <div class="mb-3">
                <h5 class="fw-bold text-info mb-0">Past Activity &amp; Completed Games</h5>
                <small class="text-light opacity-75">Reservations and Open Play sessions from previous days automatically move here.</small>
              </div>
              <div class="table-responsive border border-secondary rounded-3">
                <table class="table table-dark table-hover align-middle mb-0 small">
                  <thead>
                    <tr>
                      <th>Booking ID</th>
                      <th>Type</th>
                      <th>Court / Open Play Session</th>
                      <th>Date Played</th>
                      <th>Time Slot</th>
                      <th>Amount</th>
                      <th>Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $reshistory = sqlsrv_query($connect, "SELECT * FROM bookings WHERE player_id = '$activeid' AND booking_date < '$todaydate' ORDER BY booking_date DESC, booking_id DESC");
                    $hashistory = false;
                    while ($hist = sqlsrv_fetch_array($reshistory)) {
                        $hashistory = true;
                        $htype = ($hist['status'] == 'open play joined') ? 'Open Play' : 'Court Rental';
                        echo '
                        <tr>
                          <td class="fw-bold text-info">#' . $hist['booking_id'] . '</td>
                          <td><span class="badge bg-info text-dark">' . $htype . '</span></td>
                          <td class="fw-bold">' . utf8_encode($hist['venue_name']) . '</td>
                          <td>' . $hist['booking_date'] . '</td>
                          <td>' . $hist['time_slot'] . '</td>
                          <td>&#8369;' . $hist['rate'] . '</td>
                          <td><span class="badge bg-secondary">COMPLETED</span></td>
                        </tr>';
                    }
                    if (!$hashistory) {
                        echo '<tr><td colspan="7" class="text-center text-light opacity-75 py-4">No past games in your history yet.</td></tr>';
                    }
                    ?>
                  </tbody>
                </table>
              </div>
            </section>

          </div>
        </div>
      </div>

    </div>
  </main>

  <footer class="container-fluid px-4 px-lg-5 pb-4">
    <div class="bg-ctto">Background Photo CTTO: Paloo PH Court</div>
  </footer>

  <div class="modal fade" id="quickbookmodal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content bg-navy text-light border border-secondary rounded-3 overflow-hidden">
        <div class="modal-header bg-navy text-white border-bottom border-secondary">
          <h5 class="modal-title fw-bold">Book a Court</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form action="pdboard.php" method="post">
          <div class="modal-body p-4">
            <div class="row g-4 align-items-center mb-3">
              <div class="col-12 col-md-5">
                <img id="modalCourtPreviewImg" src="<?php echo htmlspecialchars($firstcourtimg); ?>" alt="Court Preview" class="modal-court-preview rounded-3 shadow-sm">
                <div class="mt-2 bg-slate-navy border border-secondary rounded p-2">
                  <small class="text-info d-block" id="modalCourtPreviewAddr"><?php echo htmlspecialchars($firstcourtaddr); ?></small>
                </div>
              </div>

              <div class="col-12 col-md-7">
                <label class="form-label fw-bold text-info">Select Venue</label>
                <select class="form-select bg-slate-navy text-light border-secondary mb-3" name="court_id" id="modalCourtSelect" onchange="updateModalCourtPreview()" required>
                  <?php foreach ($modalcourts as $mc): ?>
                    <option value="<?php echo $mc['court_id']; ?>"
                            data-img="<?php echo htmlspecialchars($mc['image_url']); ?>"
                            data-addr="<?php echo htmlspecialchars(utf8_encode($mc['address'])); ?>">
                      <?php echo strtoupper($mc['city']) . ' - ' . utf8_encode($mc['court_name']) . ' (&#8369;' . $mc['hourly_rate'] . '/hr)'; ?>
                    </option>
                  <?php endforeach; ?>
                </select>

                <label class="form-label fw-bold text-info">Date</label>
                <input type="date" class="form-control bg-slate-navy text-light border-secondary" name="booking_date" min="<?php echo $todaydate; ?>" value="<?php echo $todaydate; ?>" required style="color-scheme: dark;">
              </div>
            </div>

            <div class="border-top border-secondary pt-3">
              <label class="form-label fw-bold text-info">Select Time Slot(s) &mdash; Single or Multiple Hours</label>
              <div class="row g-2">
                <?php foreach ($allslots as $idx => $slabel): ?>
                  <div class="col-6 col-sm-3">
                    <div class="form-check bg-slate-navy border border-secondary rounded-2 px-2 py-2">
                      <input class="form-check-input ms-0 me-1" type="checkbox" name="time_slots[]" value="<?php echo $slabel; ?>" id="mslot_<?php echo $idx; ?>">
                      <label class="form-check-label small fw-bold text-light" for="mslot_<?php echo $idx; ?>"><?php echo strtoupper($slabel); ?></label>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <div class="modal-footer border-secondary">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="book_court" class="btn btn-sky px-4">Confirm Booking</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // switch tab and scroll down
    function openDashboardTab(tabBtnId) {
      var tabBtn = document.getElementById(tabBtnId);
      if (tabBtn) {
        var tab = new bootstrap.Tab(tabBtn);
        tab.show();
        document.getElementById('dashboardTabsCard').scrollIntoView({ behavior: 'smooth' });
      }
    }

    // change court photo and address in modal
    function updateModalCourtPreview() {
      var sel = document.getElementById('modalCourtSelect');
      var opt = sel.options[sel.selectedIndex];
      var imgUrl = opt.getAttribute('data-img');
      var addr = opt.getAttribute('data-addr');
      if (imgUrl) {
        document.getElementById('modalCourtPreviewImg').src = imgUrl;
      }
      document.getElementById('modalCourtPreviewAddr').textContent = addr;
    }

    // select court card and fill booking panel
    function selectvenuecard(courtid, courtname, courtaddr, courtrate, courtimg) {
      var allcards = document.querySelectorAll('.venue-card');
      for (var i = 0; i < allcards.length; i++) {
        allcards[i].classList.remove('border-primary', 'border-2', 'bg-primary', 'bg-opacity-25');
        allcards[i].classList.add('border-secondary', 'bg-slate-navy');
      }

      var activeCard = document.getElementById('venuecard-' + courtid);
      activeCard.classList.remove('border-secondary', 'bg-slate-navy');
      activeCard.classList.add('border-primary', 'border-2', 'bg-primary', 'bg-opacity-25');

      document.getElementById('directcourtid').value = courtid;
      document.getElementById('selectedvenuename').textContent = courtname + ' (₱' + courtrate + ' / hr)';
      document.getElementById('selectedvenueaddr').textContent = courtaddr;
      if (courtimg) {
        document.getElementById('selectedvenueimg').src = courtimg;
      }
    }

    // filter court cards by city or venue
    function filterVenueCatalog() {
      var cityVal = document.getElementById('venueCityFilter').value.toLowerCase();
      var courtVal = document.getElementById('venueCourtFilter').value;
      var cards = document.querySelectorAll('.venue-item-col');

      for (var i = 0; i < cards.length; i++) {
        var cardCity = cards[i].getAttribute('data-city');
        var cardCourtId = cards[i].getAttribute('data-courtid');
        var matchCity = (cityVal === 'all' || cardCity.includes(cityVal));
        var matchCourt = (courtVal === 'all' || cardCourtId === courtVal);

        cards[i].style.display = (matchCity && matchCourt) ? '' : 'none';
      }
    }
  </script>
</body>
</html>