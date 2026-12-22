<?php
$omsIst = new DateTimeZone('Asia/Kolkata');
$omsToday = (new DateTimeImmutable('now', $omsIst))->format('Y-m-d');
$omsStart7 = (new DateTimeImmutable('now', $omsIst))->modify('-7 days')->format('Y-m-d');
