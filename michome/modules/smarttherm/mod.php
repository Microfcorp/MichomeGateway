<?
$STMichomeModule = new MichomeModule("SmartTherm", MichomeModuleType::ModuleCore); //Extension
$STMichomeModule->BaseClass = new MichomeModuleCore("SmartTherm", "Модуль соединения с устройтсвом SmartTherm посредством MQTT броккера", "", [], [["{modir}/smarttherm.php?module={id}", "Мониторинг контроллера SmartTherm"]], __FILE__);

$STMichomeModule->BaseClass->SettingsFunction = function($modClass) {
    echo "<script>
			function request_bolid(val){
				postAjax('/michome/modules/bolid_c2000/api/request_bolid.php?device='+val, 'POST', '', function(d){
						const resp = JSON.parse(d);
						
						alert('Обнаружен прибор: ' + resp['device']['device_name']);
					});
			}
			function open_bolid(val){
				document.location = 'modules/bolid_c2000/bolidmodules.php?device='+val;
			}
		 </script>";
	
	echo "<br />";
	echo "<p>Удаленные устройства SmartTherm:</p><table><tr><th>ID устройства</th><th>Топик устройства</th></tr>";
	foreach($modClass->GetParamsType($this, "ToSend") as $tmp){
		echo "<tr><td class='scenesT'><input id='name".$tmp->ID."' style='width:150px;height:20px;' type='text' value='".$tmp->ParamName."'></td><td class='scenesT'><input id='val".$tmp->ID."' style='width:500px;height:20px;' type='text' value='".$tmp->ParamValue."'></td><td class='scenesT'><input type='button' onclick='saveParam(".$tmp->ID.", name".$tmp->ID.".value, val".$tmp->ID.".value)' value='Сохранить'></td><td class='scenesT'><input onclick='removeParam(".$tmp->ID.")' type='button' value='Удалить'></td><td class='scenesT'><input onclick='request_bolid(".$tmp->ParamName.")' type='button' value='Опросить'></td><td class='scenesT'><input onclick='open_bolid(".$tmp->ParamName.")' type='button' value='Перейти к прибору'></td></tr>";
	}
	echo "<tr><td><input onclick='addParam(\"ToSend\")' type='button' value='Добавить'></td></tr></table>";
	echo "<br />";
	//count=1;CH1=OFF;Err1=OpenTherm не подключен;Flame1=OFF;HW1=OFF;OT1=OFF;Relay1=OFF;T11=21.875;T21=43.379;Tindoor1=None;Toutdoor1=None;cmd1=OFF;cmdCH1=OFF
	echo "<p>Данные модуля добавляет следующие параметры для чтения: <br />
				count - Число узлов в сети, <br />
				CH{ID устройства}         - Что то включено, <br />
				Err{ID устройства}        - Текущее состояние, <br />
				Flame{ID устройства}      - Состояние горелки, <br />
				Modulation{ID устройства} - Модуляция горелки, <br />
				HW{ID устройства}         - Состояние чего то, <br />
				OT{ID устройства}         - Состояние чего то, <br />
				Relay{ID устройства}      - Состояние реле, <br />
				T1{ID устройства}         - Значение с датчика температуры 1, <br />
				T2{ID устройства}         - Значение с датчика температуры 2, <br />
				Tindoor{ID устройства}    - Значение температуры в помещении, <br />
				Toutdoor{ID устройства}   - Значение температуры на улице, <br />
				cmd{ID устройства}        - Текущая команда, <br />
				cmdCH{ID устройства}      - Еще команда, <br />
		  </p>";
};
$STMichomeModule->BaseClass->InstallFunction = function($modClass) {
    $modClass->GetSettingORCreate($this, 'MQTT_Brokker', '192.168.0.0', 'Адрес для подключения к MQTT-броккеру');
    $modClass->GetSettingORCreate($this, 'MQTT_Login', 'admin', 'Логин для подключения к брокееру');
    $modClass->GetSettingORCreate($this, 'MQTT_Password', 'admin', 'Пароль для подключения к брокееру');
};

$STMichomeModule->BaseClass->InitialFunction = function($modClass) {
    /*$this->ConstantON("Bolid", "shstat", "^shstat_1_2; - Возвращает состояние шлейфа (в реальном времени) на приборе {1}, шлейф {2}", function($expl) use($modClass): string 
    {
	    $deviceID = intval($expl[0]);
	    $shID = intval($expl[1])-1;
	   
	    $gateways = $modClass->GetSettingORCreate($this, 'EthernetAddress', '192.168.0.0', '')->Value;
		$gateways_key = "";
		foreach(explode(',', $gateways) as $tmp)
			$gateways_key = $gateways_key . "-g ".$tmp ." ";

		$binPath = ServerPath . "/modules/bolid_c2000/bolid_reader";
		$bolid_resp = shell_exec($binPath . " " . $gateways_key . " -d $deviceID -j");
		$bolid_resp = json_decode($bolid_resp, true);
		$sh = $bolid_resp['zones'][$shID]['status_text'];
		return $sh;
    }, 2);*/

};

$STMichomeModule->BaseClass->POSTFunction = function($arrayData) {
    
};

//Каждую минуту смотрит на ошибки и изменения критичных данных
$STMichomeModule->BaseClass->CronFunction = function($modClass) {
	
	$ip = $modClass->GetSettingORCreate($this, 'MQTT_Brokker', '192.168.0.0', 'Адрес для подключения к MQTT-броккеру')->Value;
    $login = $modClass->GetSettingORCreate($this, 'MQTT_Login', 'admin', 'Логин для подключения к брокееру')->Value;
    $pass = $modClass->GetSettingORCreate($this, 'MQTT_Password', 'admin', 'Пароль для подключения к брокееру')->Value;
	$data = "count=".count($modClass->GetParamsType($this, "ToSend"));
	$temp = 0;
	$isSucDATA = false;
	
	foreach($modClass->GetParamsType($this, "ToSend") as $tmp){
		$idST = $tmp->ParamName;
		$topicST = $tmp->ParamValue;
		
		try {
			$mqtt = new SimpleMqttClient($ip, 1883, $login, $pass);
			$mqtt->connect();

			// Читаем всё из aha/ST/ в течение 1 секунды
			// Третий параметр (true) обрежет 'aha/ST/' в ключах массива
			$topics = $mqtt->readTopics($topicST.'/#', 1.0, true);
			$sensors = [];

			foreach ($topics as $topic => $value) {
				// Например, берем только топики состояния (заканчиваются на /stat_t)
				if (preg_match('#(?:^|/)ST_([^/]+)/stat_t$#', $topic, $matches)) {
					$sensorName = $matches[1] . $idST;
					$sensors[$sensorName] = $value;
				}
			}
			
			if(count($sensors) < 1)
				continue;
			
			$curCode = $sensors['Err'.$idST];
			$lastbd = $this->GetPosledDataType('1', 'SmartTherm');
			$lastCode = $lastbd->GetFromName('Err'.$idST);
			
			if($curCode == $lastCode || $lastCode == null || $curCode == null)
				continue;
			
			$isSucDATA = true;
			
			if($temp == 0 && (isset($sensors['T'.$idST.'1']) || isset($sensors['T'.$idST.'2']))){
				$temp = (isset($sensors['T'.$idST.'1']) ? $sensors['T'.$idST.'1'] : $sensors['T'.$idST.'2']);
			}

			$parts = array_map(
				fn($key, $val) => "{$key}={$val}",
				array_keys($sensors),
				$sensors
			);			

			$resultString = implode(';', $parts);
			$data = $data . ';' . $resultString;

			$mqtt->disconnect();
		} catch (RuntimeException $e) {
			echo 'Ошибка: ' . $e->getMessage() . PHP_EOL;
		}
		
		echo $data;		
		
		if($isSucDATA){
			$guery = "INSERT INTO `michom`(`ip`, `type`, `temp`, `data`) VALUES ('localhost', 'SmartTherm', '$temp', '$data')";
			$result = mysqli_query($this->link, $guery);
		}
	}
	
};

//Каждые 10 минут читаем значени в БД
$STMichomeModule->BaseClass->CronFunction10min = function($modClass) {
	
	$ip = $modClass->GetSettingORCreate($this, 'MQTT_Brokker', '192.168.0.0', 'Адрес для подключения к MQTT-броккеру')->Value;
    $login = $modClass->GetSettingORCreate($this, 'MQTT_Login', 'admin', 'Логин для подключения к брокееру')->Value;
    $pass = $modClass->GetSettingORCreate($this, 'MQTT_Password', 'admin', 'Пароль для подключения к брокееру')->Value;
	$data = "count=".count($modClass->GetParamsType($this, "ToSend"));
	$temp = 0;
	$isSucDATA = false;
	
	foreach($modClass->GetParamsType($this, "ToSend") as $tmp){
		$idST = $tmp->ParamName;
		$topicST = $tmp->ParamValue;
		
		try {
			$mqtt = new SimpleMqttClient($ip, 1883, $login, $pass);
			$mqtt->connect();

			// Читаем всё из aha/ST/ в течение 1 секунды
			// Третий параметр (true) обрежет 'aha/ST/' в ключах массива
			$topics = $mqtt->readTopics($topicST.'/#', 1.0, true);
			$sensors = [];

			foreach ($topics as $topic => $value) {
				// Например, берем только топики состояния (заканчиваются на /stat_t)
				if (preg_match('#(?:^|/)ST_([^/]+)/stat_t$#', $topic, $matches)) {
					$sensorName = $matches[1] . $idST;
					$sensors[$sensorName] = $value;
				}
			}
			
			if(count($sensors) < 1)
				continue;
			
			$isSucDATA = true;
			
			if($temp == 0 && (isset($sensors['T'.$idST.'1']) || isset($sensors['T'.$idST.'2']))){
				$temp = (isset($sensors['T'.$idST.'1']) ? $sensors['T'.$idST.'1'] : $sensors['T'.$idST.'2']);
			}

			$parts = array_map(
				fn($key, $val) => "{$key}={$val}",
				array_keys($sensors),
				$sensors
			);			

			$resultString = implode(';', $parts);
			$data = $data . ';' . $resultString;

			$mqtt->disconnect();
		} catch (RuntimeException $e) {
			echo 'Ошибка: ' . $e->getMessage() . PHP_EOL;
		}
		
		echo $data;		
		
		if($isSucDATA){
			$guery = "INSERT INTO `michom`(`ip`, `type`, `temp`, `data`) VALUES ('localhost', 'SmartTherm', '$temp', '$data')";
			$result = mysqli_query($this->link, $guery);
		}
	}
	
};

$MODs["SmartTherm"] = $STMichomeModule;
?>