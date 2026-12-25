<?php include_once(__DIR__."//..//..//../site/mysql.php"); ?>
<?php include_once(__DIR__."//..//..//../site/secur.php"); ?>
<?php include_once(__DIR__."//../../lib/michom.php"); ?>
<?
$API = new MichomeAPI('localhost', $link); 

$device = $_GET['device'] ?? NULL;
$mode = $_GET['mode'] ?? "unique";
$date = $_GET['date'] ?? date('Y-m-d');
$table = [];

if($device){
	
	$dataBD = $API->GetDataForDay("1", $date)->SortType('BolidMaster')->SortByID()->BDDatas();	
	
	// Инициализируем ДО основного цикла перебора данных
	$lastStatuses = [];
	$table = [];
	foreach($dataBD as $tmp){
		$data = $tmp->SelectData();
		
		$result = array();
		// Экранируем переменную для безопасности внутри регулярного выражения
		$escapedId = preg_quote((string)$device, '/');

		// Шаблон: начало строки -> (status или adc) -> $device -> (остальные цифры) -> конец строки
		$pattern = '/^(status|adc)' . $escapedId . '(\d+)$/';

		foreach ($data as $key => $value) {
			if (preg_match($pattern, $key, $matches)) {
				$type   = $matches[1]; // 'status' или 'adc'
				$subNum = $matches[2]; // Вторая цифра ('1', '2', '4')

				// Группируем по второй цифре для удобного доступа
				$result[$subNum][$type] = $value;
				if($type == 'status')
					$result[$subNum]['statusText'] = codeBolidParse($value);
			}
		}
	
		if(count($result) > 0)
			$table[] = array('data'=>$result, 'bolidID'=>$device, 'module'=>$tmp->GetFromName('ip'), 'date'=>$tmp->GetFromName('date'));		
	}
	
	if ($mode === 'unique' && !empty($table)) {
		// 1. Сначала находим шлейфы, которые вообще меняли статус хоть раз за всю выборку
		$statusesHistory = [];
		foreach ($table as $row) {
			$devId = $row['bolidID'];
			foreach ($row['data'] as $subNum => $item) {
				$statusesHistory[$devId][$subNum][$item['status']] = true;
			}
		}

		// 2. Фильтруем записи
		$lastStatuses = [];
		// Коды статичных (спокойных) состояний, с которых НЕ начинается активное событие
		// (например: 109 - Снят с охраны, 24 - Взят под охрану)
		$staticStatuses = ['109', '24']; 

		foreach ($table as $rowIndex => &$row) {
			$devId = $row['bolidID'];

			foreach ($row['data'] as $subNum => $item) {
				$currentStatus = (string)($item['status'] ?? '');
				
				// Правило А: Если шлейф за всю выборку имел только 1 статус (как шлейф 4) — удаляем навсегда
				if (count($statusesHistory[$devId][$subNum] ?? []) <= 1) {
					unset($row['data'][$subNum]);
					continue;
				}

				// Правило Б: Первое появление шлейфа в выборке
				if (!isset($lastStatuses[$devId][$subNum])) {
					$lastStatuses[$devId][$subNum] = $currentStatus;

					// Если это просто фоновый статус (например, "Снят с охраны" у Шлейфа 2) — скрываем,
					// чтобы показать только момент реального перехода.
					// А если это переходный статус ("Задержка взятия" у Шлейфа 1) — оставляем!
					if (in_array($currentStatus, $staticStatuses, true)) {
						unset($row['data'][$subNum]);
					}
					continue;
				}

				// Правило В: Все последующие записи — оставляем только при смене статуса
				if ($lastStatuses[$devId][$subNum] === $currentStatus) {
					unset($row['data'][$subNum]);
				} else {
					$lastStatuses[$devId][$subNum] = $currentStatus;
				}
			}

			// Удаляем снимок, если в нём не осталось ни одного изменившегося шлейфа
			if (empty($row['data'])) {
				unset($table[$rowIndex]);
			}
		}
		unset($row);

		$table = array_values($table);
	}
}
//print_r($table);
?>
<!Doctype html>
<html>
<head>
<title>Журнал событий Bolid C2000</title>
<link rel="stylesheet" type="text/css" href="/michome/styles/style.css"/>
<style>
	.tooltip-span {
		display: inline-block;
		max-width: 200px; /* ширина в которой будет обрезаться текст */
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis; /* многоточие */
		vertical-align: bottom;
		cursor: pointer;
	}
	/* стиль контейнера */
	.tooltip-container {
		position: relative;
		display: inline-block;
		max-width: 350px; /* ширина обрезки */
	}

	/* сам текст */
	.tooltip-text {
		display: inline-block;
		white-space: nowrap;
		max-width: 350px;
		overflow: hidden;
		text-overflow: ellipsis;
		cursor: pointer;
	}

	/* скрытая плашка */
	.tooltip-box {
		visibility: hidden;
		opacity: 0;
		width: max-content;
		max-width: 600px;
		background-color: #333;
		color: #fff;
		text-align: left;
		border-radius: 8px;
		padding: 10px;
		position: absolute;
		z-index: 10;
		bottom: 100%; /* появляется сверху */
		left: 0%;
		transform: translateX(-50%) translateY(-8px);
		transition: opacity 0.3s, visibility 0.3s;
	}

	/* показать плашку при наведении */
	.tooltip-container:hover .tooltip-box {
		visibility: visible;
		opacity: 1;
	}
</style>
<script type="text/javascript" src="/site/MicrofLibrary.js"></script>
<script type="text/javascript" src="/michome/libmichome.js"></script>
<script type="text/javascript">	
	var deviceID = "<? echo $device; ?>";
	
	//window.setTimeout("FromLoadPage()", 1);
  </script>
</head>
<body>
		<div class = "body_alfa"></div>
		<div class = "body">
			<div class = "title_menu">Управление Michome. Журнал событий Bolid C2000 - Прибор <? echo $device; ?></div>
			<div style="text-align: left;" class = "com">
                <div style="width: 100%; height: auto;" class = "components">
					<div class = "components_alfa">
						<div style="width: 100%" class = "components_text">
							<div>
								<label for="log-date"><b>Дата журнала:</b></label>
								<input 
									style="border-radius: 3px; border-color: #0000ff75; height: 28px;"
									class="calendarInput"
									type="date" 
									id="log-date" 
									value="<?= htmlspecialchars($_GET['date'] ?? date('Y-m-d')) ?>" 
									onchange="if(this.value) { var s = window.location.search; s = /[?&]date=/.test(s) ? s.replace(/([?&]date=)[^&]*/, '$1' + this.value) : (s ? s + '&' : '?') + 'date=' + this.value; window.location.search = s; }"
								>
							</div>
							<br />
							<div>
								<table style="width: 100%; text-align: start; padding: 0; margin: 0; font-size: large; display: inline-block;">
									<tr>
										<th class="logcell">Дата и время</th>
										<th class="logcell">Адрес шлюза</th>
										<th class="logcell">Прибор</th>
										<th class="logcell">Номер шлейфа</th>
										<th class="logcell">Состояние</th>
									</tr>
									<?php
									foreach($table as $tmp){
										foreach($tmp['data'] as $n => $v){
											echo "<tr>";
											echo "<td class='logcell' style='color: gray;'><b>".$tmp['date']."</b></td>";
											echo "<td class='logcell' style='color: blueviolet;'>".$tmp['module']."</td>";
											echo "<td class='logcell' style='color: orangered;'>".$tmp['bolidID']."</td>";
											echo "<td class='logcell' style='color: #56d8b7;'>".$n."</td>";
											echo "<td class='logcell' style='color: ghostwhite;'> Шлейф $n - ".$v['statusText']."</td>";
											echo "</tr>";
										}
									}
									?>
								</table>
							</div>					
                        </div>
					</div>
				</div>               
			</div>
		</div>
        
		<?php require_once(__DIR__."//..//..//../site/verhn.php");?>        
</body>

</html>
