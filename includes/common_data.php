<?php

function parse_input($caption, $var, $list, $form) {
	echo "<label>" . $caption;
		echo "<select name='" . $var . "'>";
			echo "<option value=-1>Not set</option>";
				foreach($list as $index => $nam) {
                    if (array_key_exists($var, $form) && $form[$var]==$index)
    					echo "<option selected value=" . e($index) . ">" . e($nam) . "</option>";
                    else
                        echo "<option value=" . e($index) . ">" . e($nam) . "</option>";
                }
		echo "</select>";
	echo "</label>";
}

function parse_output($data) {
    foreach($data as $key => $value) {
        //echo $key;
        //print_r($value);
        if (is_array($value)) {
            //if (is_string($key)) echo "<label><b>$key</b></label> <br>";
            //else echo "<label><b>$key</b></label> <br>";
            //echo "<table>";
            foreach ($value as $subkey => $subvalue) {
                if (is_array($subvalue)) {
                    //echo "<label><b>$subkey</b></label> <br>";
                    echo "<fieldset>";
                    echo "<legend>" . $subkey . "</legend>";
                    //echo "<tr>";
                    echo "<table>";
                    foreach ($subvalue as $arraykey => $arrayitem) {
                        //echo "<tr>";
                        //print_r($arrayitem);
                        if (is_array($arrayitem)) {
                            echo "<tr>";
                            foreach ($arrayitem as $itemkey => $item) {
                                if (!is_int($itemkey)) {
                                    echo "<td><label><b>$itemkey:</b></label>";
                                    echo "<input readonly value='" . e($item) . "' /></td>";
                                }
                                else 
                                    echo "<td>" . $item . "</td>";
                            }
                            echo "</tr>";
                        }
                        else {
                            echo "<tr>";
                           // echo $arraykey . ' <> ' . $arrayitem;
                            if (!is_int($arraykey)) {
                                echo "<td><label><b>$arraykey:</b></label> ";
                                echo "<input readonly value='" . e($arrayitem) . "' /></td>";
                            }
                            else 
                                    echo "<td>" . $arrayitem . "</td>";
                            echo "</tr>";
                        }
                        //echo "</tr>";
                    }
                    echo "</table>";
                    echo "</fieldset>";
                    //echo "</br>";
                } else {
                    echo "<label><b>$subkey:</b></label> <br>";
                    echo "<input readonly value='" . e($subvalue) . "' />";
                }
            }
            //echo "</table>";
        } else {
            echo "<label><b>$key:</b></label> <input readonly value='" . e($value) . "' /> <br>";
        }
        //echo "<label><b>$key:</b></label> <input readonly value='$value' /> <br>";
    } 
}

?>