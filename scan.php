<?php
include "functions.php";

sleep(1);
switch ($_GET["op"]) {
	case "get_interface":
		echo $INTERFACE;
	break;
	case "directory":
		if (file_exists($SHARED_DIR)) {
			$test_file = $SHARED_DIR."/test";
			file_put_contents($test_file,"TEST");
			if (file_exists($test_file)) {
				echo "OK";
				unlink($test_file);
			}
			else echo "WRITE ERROR";
		}
		else echo "DIRECTORY DOESN'T EXISTS";
	break;
	case "redis":
		try {
			$ret = ping_redis();
			if ($ret===false) {
				echo "Can't ping redis-server";
			}
			else echo "OK";
		} catch (RedisException $e) {
			echo "RedisException caught: " . $e->getMessage();
		}
	break;
	case "system":
		$arr = array("STATUS" => 0);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("system",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "check_system":
		$arr = check_response("system");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				if ($key=="system") {
					if ($data["INSTALL_STATUS"]==2) echo "NEW";
					elseif ($data["INSTALL_STATUS"]==1) {
						if ($_GET["services"]==1) {
							echo "<table><tr><td><b>Service/Container</b></td><td><b>Image</b></td><td><b>Status</b></td><td><b>Action</b></td></tr></table>";
							foreach ($data["INSTALLED_SERVICES"] as $service_name => $object) {
								//echo base64_decode($content);
								show_service($service_name, $object["running"]);
							}
							echo "<br>";
						}
						else {
							if (empty($data["HTPASSWD"])) echo "EXISTS";
							else {
								$auth_file = "/tmp/.htpasswd";
								file_put_contents($auth_file,base64_decode($data["HTPASSWD"]));
								echo "AUTH";
							}
						}
					}
					remove_response("$key");
				}
			}
		}
		else echo "WAIT";
	break;
	case "check_install": // called in install.js - check if install process has finished
		$arr = check_response("install");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				//echo $key."-".$_GET["key"];
				if ($key=="install") { // if install key moved to web_out
					if ($data["INSTALL_STATUS"]>0) {
						remove_response("$key");
						echo "INSTALLED";
					}
				}
			}
		}
		else echo "NOT EXISTS"; // TODO - check if in progress or just not exists ???
	break;
	case "services":
		$arr = array("STATUS" => 0);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("services",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "check_services":
		$arr = check_response("services");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				if ($key=="services") {
					if ($data["INSTALL_STATUS"]==2) echo "NEW";
					elseif ($data["INSTALL_STATUS"]==1) {
						echo "<table><tr><td><b>Service/Container</b></td><td><b>Image</b></td><td><b>Status</b></td><td><b>Action</b></td></tr></table>";
						foreach ($data["INSTALLED_SERVICES"] as $service_name => $object) {
							//echo base64_decode($object["content"]);
							show_service($service_name, $object["running"]);
						}
						echo "<br>";
					}
					remove_response("$key");
				}
			}
		}
		else echo "WAIT";
	break;
	case "updates":
		$arr = array("STATUS" => 0);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("updates",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "check_updates":
		$arr = check_response("updates");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				if ($key=="updates") {
					if ($data["INSTALL_STATUS"]==1) {
						echo "<table><tr><td><b>Service/Container</b></td><td><b>Image</b></td><td><b>Status</b></td><td><b>Action</b></td></tr></table>";
						foreach ($data["INSTALLED_SERVICES"] as $service_name => $object) {
							show_service_update($service_name, trim($object["update"]), trim($object["uptodate"]), trim($object["error"]));
						}
						echo "<br>";
					}
					remove_response("$key");
				}
			}
		}
		else echo "WAIT";
	break;
	case "deployments":
		$arr = array("STATUS" => 0);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("deployments",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "check_deployments":
		$deployments = "";
		$arr = check_response("deployments");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				if ($key=="deployments") {
					if (count($data["DEPLOYMENTS"])) {
						if ($data["DEPLOYMENTS"]["deployments"]=="NONE") $deployments = "There are no deployments.";
						else {
							foreach ($data["DEPLOYMENTS"] as $service_name => $content) {
                                                                $orig_service_name = $service_name;
								$service_name = strtolower($service_name);
								$version = $content["version"];
								$subtitle = $content["subtitle"];
								if (empty($subtitle) || $subtitle == "null") $subtitle = "";
								$icon = $content["icon"];
								if (empty($icon) || $icon == "null") $icon = "img/logo.svg"; // default icon image
								if (array_key_exists($service_name,$data["INSTALLED_SERVICES"])) $installed = "true";
								else $installed = "false";
								if (!empty($deployments)) $deployments .= ", ";
								$deployments .= '{"name": "'.$service_name.'", "orig_name": "'.$orig_service_name.'", "image": "'.$icon.'", "version": "'.$version.'", "subtitle": "'.$subtitle.'", "installed": "'.$installed.'"}';
							}
							if (!empty($deployments)) $deployments = "[{$deployments}]";
						}
					}
					else $deployments = "There are no deployments.";
					remove_response("$key");
				}
			}
		}
		else $deployments = "WAIT";
		echo $deployments;
	break;
	case "deployment":
		$arr = array("NAME" => $_GET["additional"], "ACTION" => "ask");
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("deployment",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "check_reinstall":
		$reinstall = 1;
	case "check_deployment":
		if (!isset($reinstall)) $reinstall = 0;
		$arr = check_response("deployment");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				if ($key=="deployment") {
					if ($data["STATUS"]=="0") { // ask
						$template = json_decode(base64_decode($data["TEMPLATE"]));
						$template->name = strtolower($template->name);

						// consume the response right away so the raw template request below
						// can never read this stale response again (both responses use the
						// same output/deployment.json file)
						remove_response("$key");

						$raw_template = null;
						if ($reinstall) {
							// the reinstall response replaces each select field's value with the
							// previously used value, so the option lists cannot be rebuilt from it;
							// ask the scheduler for the raw template (ACTION=ask) and poll until
							// the response arrives instead of a single fixed sleep, which raced
							// with the scheduler and produced broken option lists
							$raw_arr = array("NAME" => $template->name, "ACTION" => "ask");
							$raw_json = json_encode($raw_arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
							$sent = false;
							for ($retry=0; $retry<40; $retry++) { // wait up to ~20s in total
								if (!$sent) {
									// the scheduler deletes the input file only after writing
									// the response, so the file may still exist right now
									$sent = set_output("deployment",$raw_json);
									if (!$sent) { usleep(500000); continue; }
								}
								$raw = check_response("deployment");
								if (!empty($raw) && !empty($raw["deployment"]["TEMPLATE"])) {
									$candidate = json_decode(base64_decode($raw["deployment"]["TEMPLATE"]));
									if (!empty($candidate->name) && strtolower($candidate->name)==$template->name) {
										$raw_template = $candidate;
										remove_response("deployment");
										break;
									}
									// stale or unexpected response; drop it and keep waiting
									// for the raw template (the request is already queued)
									remove_response("deployment");
								}
								usleep(500000);
							}
						}

						echo '
						<div class="app-details">
							<div class="header-block">
							  <div class="logo-and-text">
							    <div class="applogo">
								<img src="'.$template->icon.'">
							    </div>
							    <div class="text-content">
							      <h1 class="title">'.$template->title.'</h1>
							      <h2 class="subtitle">'.$template->subtitle.'</h2>
							      <p class="description">'.$template->description.'</p>
							    </div>
							  </div>
<!--							  <button id="updatesBtn" class="notification-btn"><i class="fas fa-bell"></i> Notification</button>
-->							</div>
						';
						if ($reinstall) {
							echo '<div id="letsencrypt">';
							//var_dump($template);
                                                        $letsencrypt = check_letsencrypt();
							if (empty($letsencrypt)) echo ""; //echo "LETSENCRYPT file doesn't exists...<br><br>";
							elseif ($letsencrypt=="ERROR") echo "LETSENCRYPT file: read JSON error...<br><br>";
							else {
								$domain = "";
								foreach ($template->fields as $field) {
									if ($field->key=="DOMAIN") $domain = $field->value;
								}
								if (!empty($domain)) show_letsencrypt($letsencrypt, $domain);
							}
							echo '</div>';
						}
						$more = 0;
						echo "<form action=\"#\" method=\"post\" id=\"deploy_{$template->name}_form\">";
						echo "<div class=\"app-fields\">";
						$select_lists = array();
						foreach ($template->fields as $field) {
							if ($field->advanced) $more = 1;
							echo "<div class=\"app-field ".($field->advanced ? "advanced" : "")."\">";
							if (!empty($field->title)) echo "<div class=\"row\"><h3>".$field->title."</h3></div>";
							if (isset($field->generated)) {
								echo "<input type=\"hidden\" value=\"generated:{$field->generated}:{$field->value}\" name=\"{$field->key}\" id=\"{$template->name}_{$field->key}\" class=\"additional_{$template->name}\">";
							}
							else {
								echo "<div class=\"row\">";
								echo "<label>".$field->description."</label>";
								if ($field->type=="select") {
									echo "<div class=\"input-container\">
										<select ".($field->required=="true" ? "required" : "")." name=\"{$field->key}\" id=\"{$template->name}_{$field->key}\" class=\"additional_{$template->name}\">";
									// the option list is taken from the raw template (e.g. "False,True"
									// or "1:gmail,2:outlook"); the reinstall response only carries the
									// previously used value, so it cannot be used to rebuild the list
									$list_value = $field->value;
									if (!empty($raw_template)) {
										foreach ($raw_template->fields as $raw_field) {
											if ($raw_field->key==$field->key) {
												$list_value = $raw_field->value;
												break;
											}
										}
									}
									elseif ($reinstall && strpos((string)$list_value,",")===false) {
										// the raw template could not be fetched and the response only
										// carries the saved value; fall back to the option list that
										// was cached on the previous render
										$cached = get_saved_select_lists($template->name);
										if (!empty($cached[$field->key])) $list_value = $cached[$field->key];
									}
									// remember the resolved list so a later render can rebuild the
									// options even when the scheduler response carries only the saved value
									if (!empty($raw_template) || !$reinstall || strpos((string)$list_value,",")!==false) $select_lists[$field->key] = $list_value; // never cache a bare saved value
									// the saved value is the one from the reinstall response; when it
									// is identical to the whole option list the scheduler kept the
									// template default, which means nothing was saved for this field
									$chosen = ($reinstall && strtolower((string)$field->value) !== strtolower((string)$list_value)) ? $field->value : null;

									$options = array();
									foreach (explode(",",$list_value) as $value) {
										if ($value === "") continue; // skip empty entries
										$v_arr = explode(":",$value);
										if (empty($v_arr[1])) $v_arr[1] = $v_arr[0];
										$options[] = $v_arr;
									}
									if (empty($options)) $options[] = array("",""); // degenerate empty list
									// keep the saved value selectable even when it is missing from the
									// option list (e.g. a value that is no longer offered); matching is
									// case-insensitive so "True" still selects the "true" of the template
									$found = false;
									if ($chosen !== null && $chosen !== "") {
										foreach ($options as $option) {
											if (strtolower($option[0])==strtolower($chosen)) { $found = true; break; }
										}
										if (!$found) array_unshift($options,array($chosen,$chosen));
									}
									foreach ($options as $option) {
										$selected = ($chosen !== null && $chosen !== "" && strtolower($option[0])==strtolower($chosen)) ? " selected" : "";
										echo "<option value=\"{$option[0]}\"{$selected}>{$option[1]}</option>";
									}
									echo "	</select>
									</div>";
								}
								else echo "<div class=\"input-container\"><input ".($field->required=="true" ? "required" : "")." type=\"".(!empty($field->type) ? $field->type : "text")."\" value=\"{$field->value}\" name=\"{$field->key}\" id=\"{$template->name}_{$field->key}\" class=\"additional_{$template->name}\"></div>";
								echo "<div class=\"info-container\">
								";
								if (!empty($field->info)) echo "
									  <span class=\"info-icon\">i</span>
									  <div class=\"tooltip\">{$field->info}</div>
								";
								echo "</div>";
								echo "</div>";
								if (!empty($field->details)) echo "<div class=\"row\"><i>".$field->details."</i></div>";
							}
							echo "</div>";
						}
						if (!empty($select_lists)) save_select_lists($template->name, $select_lists);
						echo "</div>";

                                                echo "<div class=\"row buttons\">";
						if ($more) {
							echo "
							<div class=\"mb-3\" style=\"margin-right:30px;\">
							<button class=\"btn btn-lg btn-primary btn-block\" type=\"button\" id=\"more_{$template->name}_btn\">More</button>
							</div>";
						}
						if ($reinstall) {
							echo "
                                                	<div class=\"mb-3\" style=\"margin-right:30px;\">
							<button class=\"btn btn-lg btn-primary btn-block\" type=\"submit\" id=\"update_{$template->name}_btn\" onclick=\"update_deployment('{$template->name}')\">Update</button>
							</div>";
						}
						echo "
                                                <div class=\"mb-3\" style=\"margin-right:30px;\">
                                                <button class=\"btn btn-lg btn-primary btn-block\" type=\"submit\" id=\"deploy_{$template->name}_btn\">".($reinstall ? "Reinstall" : "Install")."</button>
                                                </div>";
						if ($reinstall) {
							echo "
							<div class=\"mb-3\" style=\"margin-right:30px;\">
							<button class=\"btn btn-lg btn-primary btn-block\" type=\"button\" id=\"uninstall_{$template->name}_btn\" onclick=\"uninstall('{$template->name}')\">Uninstall</button>
							</div>";
						}
						echo "<div class=\"mb-3\">
						<button class=\"btn btn-lg btn-primary btn-block\" type=\"button\" id=\"cancel_{$template->name}_btn\">Cancel</button>
						</div>";
                                                echo "
                                                </div>
						</form>
						</div>
<script>
        jQuery('.advanced').each(function() {
                jQuery(this).hide();
        });
        jQuery('#more_{$template->name}_btn').click(function() {
		currentText = jQuery(this).text();
		jQuery(this).text(currentText === 'More' ? 'Less' : 'More');
		jQuery('.advanced').each(function() {
			jQuery(this).toggle();
		});
        });
	jQuery('#deploy_{$template->name}_form').submit(function() {
		".($reinstall ? "redeploy" : "deploy")."('{$template->name}');
		return false;
	});
        jQuery('#cancel_{$template->name}_btn').click(function() {
                jQuery('div#{$template->name}').html('');
    		document.getElementById('myAppsContainer').classList.remove('hidden'); // manage3
    		document.getElementById('popup').classList.add('hidden'); // manage2
        });
</script>
						";
					}
					elseif ($data["STATUS"]=="2") { // deploy
						echo '<div class="loading">Install has finished.</div>';
						echo "<script>get_deployments();</script>";
						remove_response("$key");
					}
				}
			}
		}
		else {
			$arr = check_deploy($_GET["additional"]);
			if (!empty($arr)) { // deployment in progress
				foreach ($arr as $key=>$data) {
					if ($key=="deploy-".$_GET["additional"]) {
						if ($data["STATUS"]=="1") {
							//echo "Install in progress... Please wait...";
							echo "";
						}
						elseif ($data["STATUS"]=="2") { 
							echo '<div class="loading">Install has finished.';
							echo "<script>get_deployments();</script>";
							remove_response("$key"); // remove from output if finished so reinstall can start
						}
					}
				}
			}
			else echo ""; // no deployment, finished
		}
	break;
	case "request_letsencrypt":
		$domain = $_GET["domain"];
		$arr = array($domain => array("date" => date("Y-m-d H:i:s"), "status" => "requested"));
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("request_letsencrypt",$json)) echo "LETSENCRYPT in progress for {$domain}.<br><br>";
		else echo "ERROR";
	break;
	case "check_letsencrypt":
		$domain = $_GET["domain"];
		$letsencrypt = check_letsencrypt();
		if (empty($letsencrypt)) echo ""; //echo "LETSENCRYPT file doesn't exists...";
		elseif ($letsencrypt=="ERROR") echo "LETSENCRYPT file: read JSON error...";
		else {
			show_letsencrypt($letsencrypt, $domain);
		}
	break;
	case "edit": // update deployment after edit
	case "redeploy":
	case "deploy":
		if ($key=check_deploy($_GET["additional"])) { 
			$text="A deployment ({$_GET["additional"]}) has already started.<br>Please wait and do not start a new one...";
		}
		else {
			$text="Install in progress...";
			$fields = $_GET;
			unset($fields["op"]);
			unset($fields["additional"]);
			$algos = hash_algos();
			foreach ($fields as $field_key => $field_value) {
				$field_arr = explode(":",$field_value);
				if ($field_arr[0]=="generated") {
					if ($_GET["op"]=="edit") {
						$fields[$field_key] = $field_arr[2]; // replace with previously stored value
						continue; // do NOT regenerate values
					}

					$gen_arr = explode("|",$field_arr[1]);
					$gen_type = strtolower(trim($gen_arr[0]));

					if ($gen_type=="rand" || ($gen_type=="random" && isset($gen_arr[2]) && strtolower(trim($gen_arr[2]))=="tr")) {
						// e.g. "rand|32|tr" / "random|32|tr" -> N random bytes as URL-safe base64 (Fernet-compatible key)
						if (intval($gen_arr[1])==0) $len = 32; // default length
						else $len = $gen_arr[1];

						try { $base = base64_encode(random_bytes($len)); }
						catch (Exception $e) { $base = false; }

						if ($base === false) $output = "RAND_ERROR";
						elseif (isset($gen_arr[2]) && strtolower(trim($gen_arr[2]))=="tr") $output = strtr($base, "+/", "-_");
						else $output = $base;
					}
					else {
						if (intval($gen_arr[2])==0) $len = 10; // default length
						else $len = $gen_arr[2];

						if ($gen_arr[0]=="openssl") {
							if ($gen_arr[1]=="hex") $command = "openssl rand -hex $len";
							elseif ($gen_arr[1]=="base64") $command = "openssl rand -base64 $len";
							else $command = "openssl rand $len"; // raw
							$output = shell_exec($command);
							if ($output === null) $output = "OPENSSL_ERROR";
						}
						else {
							if ($gen_arr[0]=="random") $base = rand(100000,999999);
							elseif ($gen_arr[0]=="time") $base = time();
							elseif ($gen_arr[0]!="") $base = $gen_arr[0]; // fix string
							else $base = rand(100000,999999); // default

							if (in_array($gen_arr[1],$algos)) $base = hash($gen_arr[1],$base);
							else $base = hash("md5",$base); // default alg

							$output = substr($base,0,$len);
						}
					}
					$fields["$field_key"] = $output;
				}
			}
			//var_dump($fields); exit; // TEMP - test generated values

			$payload = base64_encode(json_encode($fields, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));
			$arr = array("NAME" => $_GET["additional"], "ACTION" => $_GET["op"], "PAYLOAD" => $payload);
			$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
			if (set_output("deployment",$json)) echo "";
			else $text .= " - ERROR";
		}
		echo $text;
	break;
	case "reinstall":
		$arr = array("NAME" => $_GET["additional"], "ACTION" => "reinstall");
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("deployment",$json)) echo "OK";
		else echo "ERROR";
	break;
        case "check_uninstall":
                $arr = check_deploy($_GET["additional"]);
                if (!empty($arr)) { // deployment in progress
                        foreach ($arr as $key=>$data) {
                                if ($key=="deploy-".$_GET["additional"]) {
                                        if ($data["STATUS"]=="1") {
                                                echo "Install in progress... You can't uninstall while in progress...";
                                        }
                                        elseif ($data["STATUS"]=="2") {
                                                echo "Install has finished...";
						echo "<script>get_deployments();</script>";
                                                remove_response("$key");
                                        }
                                }
                        }
                }
                else { // no deployment in progress -> uninstall
                        $key = "uninstall-".$_GET["additional"];
                        $arr = check_response($key);
                        if (!empty($arr)) {
                                $data = $arr[$key];
                                if ($data["STATUS"]=="1") {
                                        //echo "Uninstall in progress... Please wait... ".date("Y-m-d H:i:s");
					echo "Uninstall in progress... ";
                                }
                                elseif ($data["STATUS"]=="2") {
                                        echo "OK";
                                        remove_response("$key");
                                }
                        }
                        else echo "Uninstall in progress...";
                }
        break;
        case "uninstall":
                if ($key=check_deploy($_GET["additional"])) {
                        $text="Deploy/uninstall process has already started.<br>Please wait and do not start a new one...";
                }
                else {
                        $text="Uninstall in progress...";
                        $arr = array("NAME" => $_GET["additional"], "ACTION" => "uninstall");
                        $json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

                        if (set_output("deployment",$json)) echo "";
                        else $text .= " - ERROR";
                }
                echo $text;
        break;
        case "check_upgrade":
                $arr = check_deploy($_GET["service"]);
                if (!empty($arr)) { // deployment in progress
                        foreach ($arr as $key=>$data) {
                                if ($key=="deploy-".$_GET["service"]) {
                                        if ($data["STATUS"]=="1") {
                                                echo "Install in progress... You can't uninstall while in progress...";
                                        }
                                        elseif ($data["STATUS"]=="2") {
                                                echo "Install has finished... You can upgrade now.";
						//echo "<script>get_deployments();</script>";
                                                remove_response("$key");
                                        }
                                }
                        }
                }
		else { // no upgrade in progress -> upgrade
                        $key = "upgrade-".$_GET["service"];
                        $arr = check_response($key);
                        if (!empty($arr)) {
                                $data = $arr[$key];
                                if ($data["STATUS"]=="1") {
                                        echo "Upgrade in progress... Please wait... ".date("Y-m-d H:i:s");
                                }
                                elseif ($data["STATUS"]=="2") {
                                        echo "OK";
                                        remove_response("$key");
                                }
                        }
                        else echo "Upgrade in progress... Please wait...";
                }
        break;
        case "upgrade":
                if ($key=check_deploy($_GET["service"])) {
                        $text="Deploy/uninstall of {$_GET["service"]} has started. Please wait...";
                }
                else {
                        //$text="Deploy/uninstall of {$_GET["service"]} in progress... Please wait...";

			$arr = array("NAME" => $_GET["service"], "ACTION" => "upgrade");
			$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

			if (set_output("upgrade",$json)) $text = "OK";
			else $text = "ERROR";
                }
                echo $text;
        break;
	case "version":
		$arr = check_response("version");
		if (!empty($arr)) {
			$data = $arr["version"];
			echo "Framework version: ".$data["VERSION"]."\n";
		}
		else echo "Framework version not found\n";
		echo "Frontend version: ".file_get_contents("version.html");
	break;
	case "get_settings":
		$arr = check_response("settings");
		if (!empty($arr)) {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode($arr["settings"]);
			exit;
		}
	break;
	case "set_settings":
		remove_response("add_repository");
		$arr = array("STATUS" => 0);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("settings",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "repositories":
		$arr = array("STATUS" => 0);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("repositories",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "check_repositories":
		$arr = check_response("repositories");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				if ($key=="repositories") {
					$repos = json_decode(base64_decode($data["REPOSITORIES"]));
					foreach ($repos->repositories as $repo) {
						echo $repo."<br>";
					}
					remove_response("$key");
				}
			}
			remove_response("add_repository");
		}
		else echo "WAIT";
	break;
	case "add_repository":
		remove_response("add_repository");

		$arr = array("NEW_REPO" => $_GET["repo"]);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("add_repository",$json)) echo "OK";
		else echo "ERROR";
	break;
        case "check_vpn":
                $arr = check_response("save_vpn");
		if (!empty($arr)) {
			$data = $arr["save_vpn"];
			echo $data["STATUS"];
			if ($data["STATUS"]=="1") remove_response("save_vpn"); // vpn start has finished
		}
		else {
			$key = "check_vpn";
			$arr = array("STATUS" => 0);
			$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
			set_output($key,$json);
			sleep(1);
			$arr = check_response($key);
			if (!empty($arr)) {
				$data = $arr[$key];
				echo $data["STATUS"];
				remove_response("$key");
			}
			else echo "NO";
		}
        break;
	case "save_vpn":
		//remove_response("save_repository"); // ???

		$arr = array(
			"VPN_DOMAIN" => $_GET["vpn_domain"],
			"VPN_PASS" => $_GET["vpn_pass"],
			"LETSENCRYPT_MAIL" => $_GET["letsencrypt_mail"],
			"LETSENCRYPT_SERVERNAME" => $_GET["letsencrypt_servername"]
		);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("save_vpn",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "containers":
		$arr = array("STATUS" => 0);
		$json = json_encode($arr, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);

		if (set_output("containers",$json)) echo "OK";
		else echo "ERROR";
	break;
	case "check_containers":
		$arr = check_response("containers");
		if (!empty($arr)) {
			foreach ($arr as $key=>$data) {
				if ($key=="containers") {
					echo base64_decode($data["RESULT"]);
					remove_response("$key");
				}
			}
		}
		else echo "";
	break;
	case "docker":
		echo true;
	break;

}

?>
