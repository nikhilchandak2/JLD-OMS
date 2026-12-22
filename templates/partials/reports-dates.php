<?php
$omsIst = new DateTimeZone('Asia/Kolkata');
$omsToday = (new DateTimeImmutable('now', $omsIst))->format('Y-m-d');
$omsStart30 = (new DateTimeImmutable('now', $omsIst))->modify('-30 days')->format('Y-m-d');
