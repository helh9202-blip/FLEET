<?php
/** Staffing requirements only. No HR transmission or automatic driver assignment. */
function driver_requests_allowed(array $actor): bool {
    return in_array($actor['role_code'] ?? '', ['fleet_admin','dispatcher'], true);
}
function driver_request_reference(array $row): string {
    return 'DRQ-'.substr($row['created_at'],0,4).'-'.str_pad((string)$row['id'],3,'0',STR_PAD_LEFT);
}
function driver_request_documents(): array {
    return ['Driver’s license copy','Updated resume','Medical certificate','Training certificates'];
}
function driver_request_validate(array $input, bool $submit): array {
    $out=[];
    foreach(['reason'=>2000,'license_requirements'=>500,'preferred_skills'=>1000,'other_documents'=>1000] as $key=>$max){
        if(!is_scalar($input[$key]??'')) throw new RuntimeException('Enter valid request details.');
        $out[$key]=trim((string)($input[$key]??''));
        if(mb_strlen($out[$key])>$max) throw new RuntimeException(ucfirst(str_replace('_',' ',$key))." must not exceed $max characters.");
    }
    $count=$input['driver_count']??'';
    $out['driver_count']=$count===''?null:filter_var($count,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
    if($out['driver_count']===false||($submit&&!$out['driver_count'])) throw new RuntimeException('Enter a driver count between 1 and 100.');
    $out['needed_by']=is_string($input['needed_by']??'')?trim($input['needed_by']??''):'';
    if($out['needed_by']!==''){
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$out['needed_by']);
        if(!$date||$date->format('Y-m-d')!==$out['needed_by']||($submit&&$date<new DateTimeImmutable('today'))) throw new RuntimeException('Choose a valid needed date today or later.');
    } elseif($submit) throw new RuntimeException('Choose the date the driver is needed.');
    foreach(['assignment_type'=>['Regular assignment','Temporary assignment','Replacement'], 'priority'=>['Normal','Urgent'], 'vehicle_type'=>['Light Truck','Heavy Truck','Van','Bus','Other'], 'experience'=>['Any qualified experience','1 year or more','2 years or more','3 years or more','5 years or more']] as $key=>$values){
        $out[$key]=$input[$key]??'';
        if(!in_array($out[$key],$values,true)&&($submit||$out[$key]!==''))throw new RuntimeException('Choose a valid '.str_replace('_',' ',$key).'.');
    }
    $documents=$input['documents']??[];
    if(!is_array($documents))throw new RuntimeException('Choose valid required documents.');
    foreach($documents as $document)if(!is_string($document)||!in_array($document,driver_request_documents(),true))throw new RuntimeException('Choose valid required documents.');
    $out['documents']=array_values(array_unique($documents));
    if($submit&&($out['reason']===''||$out['license_requirements']===''))throw new RuntimeException('Enter the reason and license requirements.');
    if($submit&&!$out['documents']&&$out['other_documents']==='')throw new RuntimeException('Specify at least one required document.');
    return $out;
}
function driver_request_save(PDO $pdo,array $input,array $actor): int {
    if(!driver_requests_allowed($actor))throw new RuntimeException('Only Fleet Admin and Dispatcher may manage driver requests.');
    if(!$pdo->inTransaction())throw new RuntimeException('A transaction is required.');
    $action=$input['intent']??'';
    if(!in_array($action,['draft','submit','handoff'],true))throw new RuntimeException('Choose a valid request action.');
    $id=filter_var($input['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if($id===false)throw new RuntimeException('Invalid request.');
    $row=null;
    if($id){
        $q=$pdo->prepare('SELECT * FROM driver_requests WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch();
        if(!$row)throw new RuntimeException('Request not found.');
        if((int)($input['revision']??0)!==(int)$row['revision'])throw new RuntimeException('This request has changed. Refresh before trying again.');
    }
    if($action==='handoff'){
        if(!$row||$row['status']!=='Pending HR Submission')throw new RuntimeException('Only pending requests may be marked as manually submitted.');
        $reference=trim(is_string($input['handoff_reference']??null)?$input['handoff_reference']:'');
        if($reference===''||mb_strlen($reference)>250)throw new RuntimeException('Enter how the request was handed to HR 1 (up to 250 characters).');
        $pdo->prepare("UPDATE driver_requests SET status='Manually Submitted',handoff_at=CURRENT_TIMESTAMP,handoff_by=?,handoff_reference=?,updated_at=CURRENT_TIMESTAMP,revision=revision+1 WHERE id=?")->execute([$actor['id'],$reference,$id]);
        $status='Manually Submitted';$note='Manual handoff recorded: '.$reference;
    }else{
        if($row&&$row['status']!=='Draft')throw new RuntimeException('Only drafts can be edited.');
        $data=driver_request_validate($input,$action==='submit');$status=$action==='submit'?'Pending HR Submission':'Draft';
        $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if($row){$pdo->prepare('UPDATE driver_requests SET requirements=?,status=?,submitted_at=CASE WHEN ? = \'Pending HR Submission\' THEN CURRENT_TIMESTAMP ELSE NULL END,updated_at=CURRENT_TIMESTAMP,revision=revision+1 WHERE id=?')->execute([$json,$status,$status,$id]);}
        else{$q=$pdo->prepare('INSERT INTO driver_requests(requested_by,requirements,status,submitted_at) VALUES (?,?,?,CASE WHEN ? = \'Pending HR Submission\' THEN CURRENT_TIMESTAMP ELSE NULL END) RETURNING id');$q->execute([$actor['id'],$json,$status,$status]);$id=(int)$q->fetchColumn();}
        $note=$action==='submit'?'Request prepared for manual submission to HR 1. No electronic transmission.':'Draft saved.';
    }
    $pdo->prepare('INSERT INTO driver_request_events(request_id,actor_id,status,note) VALUES (?,?,?,?)')->execute([$id,$actor['id'],$status,$note]);
    return $id;
}
