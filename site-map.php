<?php
declare(strict_types=1);

/* ========= CONFIG =========
   Place this file in the folder you want to index
   (e.g., htdocs/YourSite/site-map.php) and open it in your browser.
*/
$ROOT     = realpath(__DIR__);
$EXCLUDE  = ['.git','node_modules','vendor','storage','cache','.idea','.vscode','.DS_Store'];
$MAX_DEPTH = isset($_GET['maxdepth']) ? max(-1, (int)$_GET['maxdepth']) : -1; // -1 = unlimited
$FORMAT    = $_GET['format'] ?? 'html';

/* ===== Helpers ===== */
function excluded(string $rel, array $exclude): bool {
  $parts = explode(DIRECTORY_SEPARATOR, $rel);
  foreach ($parts as $p) if (in_array($p, $exclude, true)) return true;
  return false;
}
function human(int $bytes): string {
  if ($bytes < 1024) return $bytes.' B';
  $units=['KB','MB','GB','TB']; $i=0; $val=$bytes/1024;
  while ($val>=1024 && $i<count($units)-1) { $val/=1024; $i++; }
  return sprintf('%.1f %s', $val, $units[$i]);
}
function listAll(string $root, array $exclude, int $maxDepth): array {
  $out=[]; $dirs=0; $files=0;
  $it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
  );
  foreach ($it as $obj) {
    $path = $obj->getPathname();
    $rel  = ltrim(str_replace($root, '', $path), DIRECTORY_SEPARATOR);
    if ($rel === '' || excluded($rel, $exclude)) continue;
    $depth = substr_count($rel, DIRECTORY_SEPARATOR) + 1;
    if ($maxDepth >= 0 && $depth > $maxDepth) continue;
    $isDir = $obj->isDir();
    if ($isDir) $dirs++; else $files++;
    $out[] = [
      'type' => $isDir ? 'dir' : 'file',
      'path' => str_replace(DIRECTORY_SEPARATOR,'/',$rel),
      'size' => $isDir ? 0 : $obj->getSize(),
      'mtime'=> $obj->getMTime(),
    ];
  }
  return [$out,$dirs,$files];
}
list($ALL,$DIRCOUNT,$FILECOUNT) = listAll($ROOT,$EXCLUDE,$MAX_DEPTH);

/* ===== Text/CSV outputs ===== */
if ($FORMAT === 'txt') {
  header('Content-Type: text/plain; charset=utf-8');
  foreach ($ALL as $row) echo $row['path'] . PHP_EOL;
  exit;
}
if ($FORMAT === 'csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="site-map.csv"');
  $f = fopen('php://output','w');
  fputcsv($f,['type','path','size_bytes','modified_iso']);
  foreach ($ALL as $row) fputcsv($f,[$row['type'],$row['path'],$row['size'],date('c',$row['mtime'])]);
  exit;
}

/* ===== HTML tree renderer ===== */
function renderTree(string $dir, string $root, array $exclude, int $maxDepth, int $level=0): string {
  $items = @scandir($dir, SCANDIR_SORT_ASCENDING) ?: [];
  $items = array_values(array_diff($items, ['.','..']));
  if (!$items) return '';
  $html="<ul>";
  foreach ($items as $name) {
    $path = $dir . DIRECTORY_SEPARATOR . $name;
    $rel  = ltrim(str_replace($root, '', $path), DIRECTORY_SEPARATOR);
    if ($rel === '' || excluded($rel, $exclude)) continue;
    if ($maxDepth >= 0 && $level+1 > $maxDepth) continue;
    $safeName = htmlspecialchars($name, ENT_QUOTES);
    $safeRel  = htmlspecialchars(str_replace(DIRECTORY_SEPARATOR,'/',$rel), ENT_QUOTES);
    if (is_dir($path)) {
      $html .= "<li class='dir'><details open><summary>📁 $safeName</summary>";
      $html .= renderTree($path,$root,$exclude,$maxDepth,$level+1);
      $html .= "</details></li>";
    } else {
      $size = filesize($path); $mtime = filemtime($path);
      $html .= "<li class='file'>📄 <a href='$safeRel' target='_blank' rel='noopener'>$safeName</a> <small>("
             . human($size) . ", " . date('Y-m-d H:i',$mtime) . ")</small></li>";
    }
  }
  $html .= "</ul>";
  return $html;
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Site Map</title>
<style>
  body{font:14px/1.4 system-ui,Segoe UI,Roboto,Arial,sans-serif;padding:16px;background:#f7f7f8}
  h1{margin:0 0 8px}
  .meta{color:#555;margin-bottom:12px}
  ul{list-style:none;margin:0 0 0 18px;padding:0}
  li{margin:2px 0}
  summary{cursor:pointer}
  .controls a{margin-right:8px}
  input[type="search"]{padding:6px 8px;width:320px;max-width:90%}
  .hidden{display:none}
</style>
</head>
<body>
  <h1>Site Map (local)</h1>
  <div class="meta">
    <?= htmlspecialchars($ROOT) ?><br>
    <?= $DIRCOUNT ?> folders · <?= $FILECOUNT ?> files
  </div>
  <div class="controls">
    <a href="?format=txt">Download list (.txt)</a>
    <a href="?format=csv">Download list (.csv)</a>
  </div>
  <input id="q" type="search" placeholder="Filter by name… (e.g., login, .php, images)">
  <div id="tree"><?= renderTree($ROOT,$ROOT,$EXCLUDE,$MAX_DEPTH); ?></div>

  <script>
    const q=document.getElementById('q');
    q.addEventListener('input',()=>{
      const term=q.value.toLowerCase();
      document.querySelectorAll('#tree li').forEach(li=>{
        const text=li.textContent.toLowerCase();
        li.classList.toggle('hidden', term && !text.includes(term));
      });
    });
  </script>
</body>
</html>
