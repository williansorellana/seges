ew App\Models\User(); $u->forceFill(['name'=>'Prueba','last_name'=>'Admin','email'=>'reinunpaola21+admi
n@gmail.com','password'=>'Prueba1234','role'=>'admin','is_active'=>true,'must_change_password'=>false,'email_ve
rified_at'=>now()])->save();                                                                                   
= true

$u = new App\Models\User(); $u->forceFill(['name'=>'Prueba','last_name'=>'Worker','email'=>'reinunpaola21+worker@gmail.com','password'=>'Prueba1234','role'=>'worker','is_active'=>true,'must_change_password'=>false,'email_verified_at'=>now()])->save();