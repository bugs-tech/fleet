<?php
function minutesBetween(?string $start, ?string $end): ?int {
  if (!$start || !$end) return null;
  $s = strtotime($start);
  $e = strtotime($end);
  if ($s === false || $e === false) return null;
  return (int) round(($e - $s) / 60);
}